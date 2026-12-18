<?php

use App\Enums\PaymentStatus;
use App\Enums\RequestStatus;
use App\Livewire\Admin\Dashboard;
use App\Models\BuyerProfile;
use App\Models\Country;
use App\Models\PartRequest;
use App\Models\Payment;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\VendorResponse;
use App\Services\DashboardMetricsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// The dashboard's three bottom panels -- Top vendors, Top buyers, People --
// all over the last 30 days up to "now".

beforeEach(function () {
    $this->freezeTime();
    $this->now = CarbonImmutable::now();
    $this->metrics = app(DashboardMetricsService::class);
    // One shared buyer for requests that only exist to carry a vendor, so
    // the factory doesn't mint a new buyer (and country) per request.
    $this->someBuyer = BuyerProfile::factory()->create();
});

/** An order confirmed to $vendor that reached received at $deliveredAt. */
function panelFulfilledOrder(VendorProfile $vendor, CarbonImmutable $deliveredAt, array $attributes = []): PartRequest
{
    return PartRequest::factory()->create([
        'buyer_id' => test()->someBuyer->id,
        'status' => RequestStatus::Received,
        'confirmed_vendor_id' => $vendor->id,
        'delivered_at' => $deliveredAt,
        ...$attributes,
    ]);
}

/** An order of $buyer's at $buyerPrice whose payment has $paymentStatus, paid at $paidAt. */
function panelPaidOrder(BuyerProfile $buyer, int $buyerPrice, CarbonImmutable $paidAt, array $attributes = [], PaymentStatus $paymentStatus = PaymentStatus::Confirmed): PartRequest
{
    $request = PartRequest::factory()->create([
        'buyer_id' => $buyer->id,
        'status' => RequestStatus::Paid,
        'buyer_price' => $buyerPrice,
        ...$attributes,
    ]);

    Payment::factory()->create([
        'part_request_id' => $request->id,
        'amount' => $buyerPrice,
        'status' => $paymentStatus,
        'paid_at' => $paymentStatus === PaymentStatus::Confirmed ? $paidAt : null,
    ]);

    return $request;
}

// --- Top vendors -----------------------------------------------------------------------

it('ranks vendors by orders fulfilled in the last 30 days', function () {
    [$a, $b, $c] = VendorProfile::factory()->count(3)->create();
    $inWindow = $this->now->subDays(3);
    $outside = $this->now->subDays(31);

    foreach (range(1, 3) as $i) {
        panelFulfilledOrder($a, $inWindow);
    }
    panelFulfilledOrder($c, $inWindow);
    panelFulfilledOrder($c, $this->now->subDays(29));
    panelFulfilledOrder($b, $inWindow);

    // None of these count for B:
    panelFulfilledOrder($b, $outside);
    panelFulfilledOrder($b, $outside);
    panelFulfilledOrder($b, $inWindow, ['status' => RequestStatus::Shipped]); // not received yet
    panelFulfilledOrder($b, $inWindow)->delete(); // soft-deleted
    panelFulfilledOrder($b, $inWindow, ['status' => RequestStatus::ProcurementFailed]); // closed, not fulfilled
    // A reference-URL order has no confirmed vendor at all.
    PartRequest::factory()->create(['buyer_id' => $this->someBuyer->id, 'status' => RequestStatus::Received, 'delivered_at' => $inWindow, 'is_url_sourced' => true]);

    $ranking = $this->metrics->topVendors($this->now);

    expect($ranking->map(fn ($row) => [$row->vendor->id, $row->fulfilled])->all())
        ->toBe([[$a->id, 3], [$c->id, 2], [$b->id, 1]]);
});

it('falls back to updated_at for a received order without delivered_at', function () {
    $vendor = VendorProfile::factory()->create();
    panelFulfilledOrder($vendor, $this->now, ['delivered_at' => null]);

    expect($this->metrics->topVendors($this->now)->sole()->fulfilled)->toBe(1);
});

it('keeps only the top 5 vendors, ties to the lower id', function () {
    $vendors = VendorProfile::factory()->count(7)->create();
    foreach ($vendors as $vendor) {
        panelFulfilledOrder($vendor, $this->now->subDay());
    }
    panelFulfilledOrder($vendors[6], $this->now->subDay());

    expect($this->metrics->topVendors($this->now)->map(fn ($row) => $row->vendor->id)->all())
        ->toBe([$vendors[6]->id, $vendors[0]->id, $vendors[1]->id, $vendors[2]->id, $vendors[3]->id]);
});

it('leaves out a vendor whose account was deleted', function () {
    $gone = VendorProfile::factory()->create();
    panelFulfilledOrder($gone, $this->now->subDay());
    $gone->user->delete();

    expect($this->metrics->topVendors($this->now))->toBeEmpty();
});

it('averages a vendor\'s quote time from invitation to real quote, over quotes in the window', function () {
    $vendor = VendorProfile::factory()->create();
    panelFulfilledOrder($vendor, $this->now->subDay());

    $quoteAfter = function (int $minutes, CarbonImmutable $invitedAt, bool $noStock = false) use ($vendor) {
        $request = PartRequest::factory()->create(['buyer_id' => $this->someBuyer->id]);
        DB::table('request_vendor')->insert(['part_request_id' => $request->id, 'vendor_id' => $vendor->id, 'invited_at' => $invitedAt]);
        $response = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendor->id, 'is_no_stock' => $noStock]);
        $response->forceFill(['created_at' => $invitedAt->addMinutes($minutes)])->save();
    };

    $quoteAfter(60, $this->now->subDays(2));
    $quoteAfter(300, $this->now->subDays(3));
    $quoteAfter(5, $this->now->subDays(4), noStock: true); // a no-stock reply isn't a quote
    $quoteAfter(9_999, $this->now->subDays(40));           // outside the window

    $row = $this->metrics->topVendors($this->now)->sole();

    expect($row->avgReplyMinutes)->toBe(180)
        ->and($row->avgReplyForHumans())->toBe('3h');
});

// --- Top buyers ----------------------------------------------------------------------

it('ranks buyers by spend on orders paid in the last 30 days', function () {
    [$a, $b, $c] = BuyerProfile::factory()->count(3)->create();
    $inWindow = $this->now->subDays(5);

    panelPaidOrder($a, 40_000, $inWindow);
    panelPaidOrder($a, 20_000, $this->now->subDays(29));
    panelPaidOrder($a, 0, $inWindow, ['is_free' => true]); // counted as an order, adds no spend
    panelPaidOrder($b, 90_000, $inWindow);
    panelPaidOrder($c, 15_000, $inWindow);

    // None of these count:
    panelPaidOrder($c, 500_000, $this->now->subDays(31));                                 // paid before the window
    panelPaidOrder($c, 500_000, $inWindow, paymentStatus: PaymentStatus::Pending);        // never confirmed
    panelPaidOrder($c, 500_000, $inWindow)->delete();                                      // soft-deleted
    $onlyFree = BuyerProfile::factory()->create();
    panelPaidOrder($onlyFree, 0, $inWindow, ['is_free' => true]);                         // ¥0 spend isn't ranked

    $ranking = $this->metrics->topBuyers($this->now);

    expect($ranking->map(fn ($row) => [$row->buyer->id, $row->spend, $row->orders])->all())
        ->toBe([[$b->id, 90_000, 1], [$a->id, 60_000, 3], [$c->id, 15_000, 1]]);
});

it('leaves out a buyer whose account was deleted', function () {
    $gone = BuyerProfile::factory()->create();
    panelPaidOrder($gone, 50_000, $this->now->subDay());
    $gone->user->delete();

    expect($this->metrics->topBuyers($this->now))->toBeEmpty();
});

// --- People -----------------------------------------------------------------------------

it('counts active and registered buyers, their countries, and active vendors of all vendors', function () {
    $japan = Country::factory()->create();
    $kenya = Country::factory()->create();

    // $this->someBuyer (its own country) is registered but never orders.
    $active = BuyerProfile::factory()->create(['country_id' => $japan->id]);
    panelPaidOrder($active, 30_000, $this->now->subDays(2));
    panelPaidOrder($active, 10_000, $this->now->subDays(3)); // two orders, one active buyer

    $freeOnly = BuyerProfile::factory()->pending()->create(['country_id' => $japan->id]);
    panelPaidOrder($freeOnly, 0, $this->now->subDay(), ['is_free' => true]); // a free order is still an order

    $lapsed = BuyerProfile::factory()->create(['country_id' => $kenya->id]);
    panelPaidOrder($lapsed, 30_000, $this->now->subDays(45));

    $gone = BuyerProfile::factory()->create(['country_id' => $kenya->id]);
    panelPaidOrder($gone, 30_000, $this->now->subDay());
    $gone->user->delete();

    [$quoting, $noStockOnly, $quotedLongAgo, $suspended] = VendorProfile::factory()->count(4)->create();
    $suspended->update(['status' => 'suspended']);
    $reply = function (VendorProfile $vendor, CarbonImmutable $at, bool $noStock = false) {
        $response = VendorResponse::factory()->create([
            'part_request_id' => PartRequest::factory()->create(['buyer_id' => $this->someBuyer->id])->id,
            'vendor_id' => $vendor->id,
            'is_no_stock' => $noStock,
        ]);
        $response->forceFill(['created_at' => $at])->save();

        return $response;
    };
    $reply($quoting, $this->now->subDays(2));
    $reply($quoting, $this->now->subDays(4));
    $reply($noStockOnly, $this->now->subDay(), noStock: true);
    $reply($quotedLongAgo, $this->now->subDays(60));
    $reply($suspended, $this->now->subDays(5));
    $reply(VendorProfile::factory()->create(), $this->now->subDay())->partRequest->delete(); // on a deleted request
    $goneVendor = VendorProfile::factory()->create();
    $reply($goneVendor, $this->now->subDay());
    $goneVendor->user->delete();

    $people = $this->metrics->people($this->now);

    expect($people->activeBuyers)->toBe(2)          // $active, $freeOnly
        ->and($people->registeredBuyers)->toBe(4)   // + someBuyer, $lapsed; not $gone
        ->and($people->buyerCountries)->toBe(3)     // someBuyer's, Japan, Kenya
        ->and($people->activeVendors)->toBe(2)      // $quoting, $suspended
        ->and($people->totalVendors)->toBe(5);      // all but $goneVendor
});

// --- the panels ---------------------------------------------------------------------------

it('renders the three panels with names, bars, and tabular figures', function () {
    $vendor = VendorProfile::factory()->create(['company_name' => 'Tokai Dismantlers']);
    panelFulfilledOrder($vendor, $this->now->subDay());
    panelFulfilledOrder($vendor, $this->now->subDay());

    $buyer = BuyerProfile::factory()->create(['company_name' => 'Acme Imports', 'country_id' => Country::factory()->create(['name' => 'Kenya'])->id]);
    panelPaidOrder($buyer, 123_400, $this->now->subDay());

    $component = Livewire::actingAs(User::factory()->admin()->create())->test(Dashboard::class);
    $html = $component->html();

    $component->assertSeeInOrder([
        __('admin.dashboard.top_vendors.heading'), 'Tokai Dismantlers',
        __('admin.dashboard.top_buyers.heading'), 'Acme Imports', '¥123,400', '1 order', 'Kenya',
        __('admin.dashboard.people.heading'), __('admin.dashboard.people.active_buyers'),
    ])
        ->assertSeeHtml('href="'.route('admin.vendors.show', $vendor).'"')
        ->assertSeeHtml('href="'.route('admin.buyers.show', $buyer).'"');

    expect($html)->toMatch('/data-vendor="'.$vendor->id.'".*?tabular-nums">2</s')
        ->and($html)->toMatch('/data-buyer="'.$buyer->id.'".*?style="width: 100%"/s')
        ->and($html)->toMatch('/data-people="buyers".*?tabular-nums">1</s')
        ->and($html)->toContain('of 1 vendor<');
});

it('shows empty states with nothing in the window', function () {
    Livewire::actingAs(User::factory()->admin()->create())->test(Dashboard::class)
        ->assertSee(__('admin.dashboard.top_vendors.empty'))
        ->assertSee(__('admin.dashboard.top_buyers.empty'));
});
