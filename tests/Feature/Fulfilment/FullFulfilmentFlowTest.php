<?php

use App\Actions\ConfirmOrderToVendorAction;
use App\Enums\DeliveryMethod;
use App\Enums\PaymentStatus;
use App\Enums\RequestStatus;
use App\Enums\ShippingMethod;
use App\Livewire\Admin\RequestDetail as AdminRequestDetail;
use App\Livewire\Buyer\RequestDetail as BuyerRequestDetail;
use App\Livewire\Vendor\Inbox;
use App\Livewire\Vendor\RequestResponse;
use App\Models\BuyerProfile;
use App\Models\CompanyAddress;
use App\Models\PartRequest;
use App\Models\Payment;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\VendorResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// Capstone for Phase 5 fulfilment (docs/prototype/fulfillment_shipment_spec.md
// §10 step 6): one paid order walked through every step on the real
// screens --
//   paid -> ordered_to_vendor -> in_transit_to_us -> at_warehouse
//        -> shipped -> received
// -- checking the status after each step, and that isolation holds at every
// step (CLAUDE.md §4): the buyer never sees the vendor or the cost, the
// vendor never sees the buyer, and the vendor sees nothing past
// at_warehouse.

it('runs the whole fulfilment flow end to end with isolation holding at every step', function () {
    config(['filesystems.default' => 's3']);
    Storage::fake('s3');

    // --- a paid order -------------------------------------------------------
    $admin = User::factory()->admin()->create();
    $buyer = BuyerProfile::factory()->create(['company_name' => 'Secret Buyer Co']);
    $buyerUser = $buyer->user;
    $vendorUser = User::factory()->vendor()->create();
    $vendor = VendorProfile::factory()->for($vendorUser)->create([
        'company_name' => 'Hidden Dismantler KK',
        'contact_person' => 'Taro Hidden',
        'delivery_method' => DeliveryMethod::Deliver,
    ]);

    $request = PartRequest::factory()->for($buyer, 'buyer')->create([
        'status' => RequestStatus::Paid,
        'cost_price' => 45_000,
        'buyer_price' => 54_000,
        'shipping_method' => ShippingMethod::Dhl,
        'shipping_fee' => 15_000,
        'shipping_recipient_name' => 'Buyer Recipient Person',
        'shipping_address_line1' => '42 Buyer Street',
    ]);
    $request->vendors()->attach($vendor->id, ['invited_at' => now()]);
    $response = VendorResponse::factory()->create([
        'part_request_id' => $request->id,
        'vendor_id' => $vendor->id,
        'cost_price' => 45_000,
    ]);
    $request->update(['selected_response_id' => $response->id]);
    Payment::factory()->create([
        'part_request_id' => $request->id,
        'amount' => 69_000,
        'status' => PaymentStatus::Confirmed,
        'paid_at' => now(),
    ]);

    // The cost (45,000) and the margin (¥9,000 -- written with the yen sign,
    // since a bare "9,000" is part of the buyer's own ¥69,000 total).
    $vendorSecrets = ['Hidden Dismantler KK', 'Taro Hidden', '45,000', '¥9,000', 'VEND-TRACK-777', 'vendor-invoices', 'Yamato'];
    $buyerSecrets = ['Secret Buyer Co', 'Buyer Recipient Person', '42 Buyer Street', 'BUY-TRACK-888', 'DHL Express'];

    // What each party can see right now, page + Livewire state + their own
    // in-app notifications.
    $buyerSees = function () use ($request, $buyerUser): string {
        $page = Livewire::actingAs($buyerUser)->test(BuyerRequestDetail::class, ['partRequest' => $request]);

        return $page->html().json_encode($page->snapshot).$buyerUser->notifications()->get()->toJson();
    };
    $vendorSees = function () use ($request, $vendorUser): string {
        $page = Livewire::actingAs($vendorUser)->test(RequestResponse::class, ['partRequest' => $request]);
        $inbox = Livewire::actingAs($vendorUser)->test(Inbox::class);

        return $page->html().json_encode($page->snapshot).$inbox->html().$vendorUser->notifications()->get()->toJson();
    };
    $assertIsolation = function (string $step) use ($buyerSees, $vendorSees, $vendorSecrets, $buyerSecrets) {
        $buyerView = $buyerSees();
        // str_contains + a message, not ->not->toContain($secret, $message):
        // toContain() treats every argument as a needle, so a message there
        // would make the negated check pass vacuously.
        foreach ($vendorSecrets as $secret) {
            expect(str_contains($buyerView, $secret))->toBeFalse("buyer saw [{$secret}] at step: {$step}");
        }

        $vendorView = $vendorSees();
        foreach ($buyerSecrets as $secret) {
            expect(str_contains($vendorView, $secret))->toBeFalse("vendor saw [{$secret}] at step: {$step}");
        }

        return $vendorView;
    };
    $statusIs = fn (RequestStatus $status) => expect($request->fresh()->status)->toBe($status);

    $statusIs(RequestStatus::Paid);
    $assertIsolation('paid');
    // The checks above really look at the buyer's page: it shows their own
    // price and total.
    expect($buyerSees())->toContain('¥54,000')->toContain('¥69,000');

    // --- admin confirms the order to the vendor ------------------------------
    app(ConfirmOrderToVendorAction::class)->execute($request->fresh(), CompanyAddress::factory()->create(['label' => 'Chiba yard']));
    $statusIs(RequestStatus::OrderedToVendor);
    $vendorView = $assertIsolation('ordered_to_vendor');
    expect($vendorView)->toContain(__('vendor.request_response.ship.form_heading'));

    // --- Leg 1: the vendor ships it to Heiwa, with an invoice ----------------
    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->set('vendor_carrier', 'yamato')
        ->set('vendor_tracking', 'VEND-TRACK-777')
        ->set('vendor_invoice', UploadedFile::fake()->create('invoice.pdf', 200, 'application/pdf'))
        ->call('markShipped')
        ->assertHasNoErrors();
    $statusIs(RequestStatus::InTransitToUs);
    $vendorView = $assertIsolation('in_transit_to_us');
    expect($vendorView)->toContain(__('vendor.request_response.ship.shipped_heading'))
        ->and($admin->notifications()->where('data->type', 'vendor_shipped')->count())->toBe(1);
    $this->actingAs($buyerUser)->get(route('admin.requests.vendor-invoice', $request))->assertForbidden();

    // --- the admin receives it at the warehouse ------------------------------
    Livewire::actingAs($admin)
        ->test(AdminRequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertSee('VEND-TRACK-777')
        ->call('markReceivedAtWarehouse')
        ->assertDispatched('toast', type: 'success');
    $statusIs(RequestStatus::AtWarehouse);
    $vendorView = $assertIsolation('at_warehouse');
    expect($vendorView)->toContain(__('vendor.request_response.ship.received_heading'))
        ->and($buyerSees())->toContain(__('statuses.buyer.at_warehouse'));

    // --- Leg 2: the admin ships it to the buyer ------------------------------
    Livewire::actingAs($admin)
        ->test(AdminRequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertSet('buyerCarrier', 'dhl_express')
        ->set('buyerTracking', 'BUY-TRACK-888')
        ->call('shipToBuyer')
        ->assertHasNoErrors();
    $statusIs(RequestStatus::Shipped);
    $vendorView = $assertIsolation('shipped');
    $buyerView = $buyerSees();
    expect($buyerView)->toContain('BUY-TRACK-888')
        ->and($buyerView)->toContain(__('buyer.request_detail.delivery_confirm_button'))
        ->and($buyerUser->notifications()->where('data->type', 'order_shipped')->count())->toBe(1)
        // The vendor sees nothing past at_warehouse: no Leg 2 label at all,
        // and the order is out of their shipped group.
        ->and(__('statuses.vendor.shipped'))->toBe('statuses.vendor.shipped')
        ->and($vendorView)->not->toContain(__('buyer.request_detail.delivery_shipped_section'))
        ->and($vendorView)->not->toContain(__('vendor.inbox.shipped_section'));

    // --- the buyer confirms receipt ------------------------------------------
    Livewire::actingAs($buyerUser)
        ->test(BuyerRequestDetail::class, ['partRequest' => $request])
        ->call('confirmDelivery')
        ->assertDispatched('toast', type: 'success');
    $statusIs(RequestStatus::Received);
    $vendorView = $assertIsolation('received');
    expect($buyerSees())->toContain(__('buyer.request_detail.delivery_delivered_section'))
        ->and($admin->notifications()->where('data->type', 'order_delivered')->count())->toBe(1)
        ->and($vendorView)->not->toContain(__('buyer.request_detail.delivery_delivered_section'))
        ->and($vendorView)->not->toContain(__('vendor.inbox.shipped_section'));

    // Every transition left its timestamp and an audit entry.
    $final = $request->fresh();
    expect($final->vendor_shipped_at)->not->toBeNull()
        ->and($final->received_at_warehouse_at)->not->toBeNull()
        ->and($final->shipped_to_buyer_at)->not->toBeNull()
        ->and($final->delivered_at)->not->toBeNull()
        ->and(Activity::query()->where('subject_id', $request->id)
            ->whereIn('event', ['order_confirmed_to_vendor', 'vendor_shipped', 'received_at_warehouse', 'shipped_to_buyer', 'delivered'])
            ->pluck('event')->all())
        ->toBe(['order_confirmed_to_vendor', 'vendor_shipped', 'received_at_warehouse', 'shipped_to_buyer', 'delivered']);
});
