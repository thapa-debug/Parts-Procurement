<?php

use App\Actions\MarkReceivedAtWarehouseAction;
use App\Actions\MarkVendorShippedAction;
use App\Enums\DeliveryMethod;
use App\Enums\RequestStatus;
use App\Exceptions\WarehouseReceiptNotAllowedException;
use App\Livewire\Admin\RequestDetail;
use App\Livewire\Vendor\RequestResponse;
use App\Models\PartRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// Stage 3 of fulfilment (docs/prototype/fulfillment_shipment_spec.md §5/§7):
// the admin marks the part received at the warehouse -- from
// in_transit_to_us for a vendor order, or ordered_to_vendor for a
// URL-sourced one -- and the request lands on at_warehouse.

beforeEach(function () {
    config(['filesystems.default' => 's3']);
    Storage::fake('s3');
});

/**
 * A vendor order the vendor has already shipped (in_transit_to_us), with an
 * invoice attached, plus an admin.
 *
 * @return array{0: PartRequest, 1: User, 2: User, 3: User}
 */
function inTransitOrder(bool $withInvoice = true): array
{
    $admin = User::factory()->admin()->create();
    [$request, $vendorUser, $otherVendorUser] = confirmedOrderWithTwoVendors(DeliveryMethod::Deliver);

    $request = app(MarkVendorShippedAction::class)->execute(
        $request, $vendorUser->vendorProfile, false, 'yamato', 'YM-4455-6677',
        $withInvoice ? UploadedFile::fake()->create('invoice.pdf', 200, 'application/pdf') : null,
    );

    return [$request, $vendorUser, $otherVendorUser, $admin];
}

function urlSourcedPurchasedOrder(): PartRequest
{
    return PartRequest::factory()->create([
        'status' => RequestStatus::OrderedToVendor,
        'is_url_sourced' => true,
        'reference_url' => 'https://example.com/part',
    ]);
}

function receiveAction(): MarkReceivedAtWarehouseAction
{
    return app(MarkReceivedAtWarehouseAction::class);
}

// --- the action ---------------------------------------------------------------

it('marks a vendor order received from in_transit_to_us', function () {
    [$request] = inTransitOrder();
    Notification::fake();
    $this->freezeTime();

    $result = receiveAction()->execute($request);

    expect($result->status)->toBe(RequestStatus::AtWarehouse)
        ->and($result->received_at_warehouse_at->toDateTimeString())->toBe(now()->toDateTimeString())
        // Leg 1 record untouched.
        ->and($result->vendor_tracking)->toBe('YM-4455-6677');

    $activity = Activity::query()->where('event', 'received_at_warehouse')->sole();
    expect($activity->subject_id)->toBe($request->id)
        ->and($activity->properties['is_url_sourced'])->toBeFalse();

    // No buyer or vendor email for this step (§8).
    Notification::assertNothingSent();
});

it('marks a URL-sourced order received straight from ordered_to_vendor -- no vendor leg', function () {
    $request = urlSourcedPurchasedOrder();

    $result = receiveAction()->execute($request);

    expect($result->status)->toBe(RequestStatus::AtWarehouse)
        ->and($result->received_at_warehouse_at)->not->toBeNull()
        ->and($result->vendor_shipped_at)->toBeNull();
});

it('refuses any other status, a second submit included, and writes nothing', function (bool $urlSourced, RequestStatus $status) {
    $request = PartRequest::factory()->create(['status' => $status, 'is_url_sourced' => $urlSourced]);

    expect(fn () => receiveAction()->execute($request))->toThrow(WarehouseReceiptNotAllowedException::class);

    expect($request->fresh()->status)->toBe($status)
        ->and($request->fresh()->received_at_warehouse_at)->toBeNull()
        ->and(Activity::query()->where('event', 'received_at_warehouse')->exists())->toBeFalse();
})->with([
    'vendor order not shipped yet' => [false, RequestStatus::OrderedToVendor],
    'vendor order still paid' => [false, RequestStatus::Paid],
    'vendor order already received' => [false, RequestStatus::AtWarehouse],
    'vendor order shipped to buyer' => [false, RequestStatus::Shipped],
    'URL order not purchased yet' => [true, RequestStatus::Paid],
    'URL order already received' => [true, RequestStatus::AtWarehouse],
    'URL order "in transit" (not its path)' => [true, RequestStatus::InTransitToUs],
]);

it('lets only an admin mark a part received', function () {
    [$request, $vendorUser] = inTransitOrder();
    $buyerUser = $request->buyer->user;

    expect(User::factory()->admin()->create()->can('markReceivedAtWarehouse', $request))->toBeTrue()
        ->and($vendorUser->can('markReceivedAtWarehouse', $request))->toBeFalse()
        ->and($buyerUser->can('markReceivedAtWarehouse', $request))->toBeFalse();

    // ... and neither can open the admin page to reach the button.
    $this->actingAs($vendorUser)->get(route('admin.requests.show', $request))->assertForbidden();
    $this->actingAs($buyerUser)->get(route('admin.requests.show', $request))->assertForbidden();
    Livewire::actingAs($vendorUser)->test(RequestDetail::class, ['partRequest' => $request])->assertForbidden();
});

// --- the admin screen ---------------------------------------------------------------

it('shows the admin the receive panel with the vendor\'s carrier, tracking and invoice link', function () {
    [$request, , , $admin] = inTransitOrder();

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('admin.request_detail.warehouse_receive_help'))
        ->assertSee(__('admin.request_detail.warehouse_receive_button'))
        ->assertSee(__('admin.request_detail.vendor_ship_method_ship'))
        ->assertSee(__('carriers.yamato'))
        ->assertSee('YM-4455-6677')
        ->assertSee(route('admin.requests.vendor-invoice', $request));
});

it('says "not attached" when the vendor sent no invoice', function () {
    [$request, , , $admin] = inTransitOrder(withInvoice: false);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('admin.request_detail.vendor_invoice_none'))
        ->assertDontSee(route('admin.requests.vendor-invoice', $request));
});

it('lets the admin mark it received, then keeps the panel as a read-only record', function () {
    [$request, , , $admin] = inTransitOrder();

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->call('markReceivedAtWarehouse')
        ->assertDispatched('toast', type: 'success')
        ->assertSee(__('admin.request_detail.warehouse_received_section'))
        ->assertSee(__('admin.request_detail.warehouse_received_at_label'))
        ->assertSee('YM-4455-6677')
        ->assertSee(route('admin.requests.vendor-invoice', $request))
        ->assertDontSee(__('admin.request_detail.warehouse_receive_button'));

    expect($request->fresh()->status)->toBe(RequestStatus::AtWarehouse);
});

it('offers just the receive action on a URL-sourced order', function () {
    $request = urlSourcedPurchasedOrder();
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('admin.request_detail.warehouse_receive_help_url'))
        ->assertDontSee(__('admin.request_detail.vendor_tracking_label'))
        ->assertDontSee(__('admin.request_detail.vendor_invoice_label'))
        ->call('markReceivedAtWarehouse')
        ->assertDispatched('toast', type: 'success');

    expect($request->fresh()->status)->toBe(RequestStatus::AtWarehouse);
});

it('does not offer the receive action before the vendor has shipped', function () {
    [$request] = confirmedOrderWithTwoVendors();
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertDontSee(__('admin.request_detail.warehouse_receive_section'))
        ->assertDontSee(__('admin.request_detail.warehouse_receive_button'));
});

it('turns a stale click into an error toast, not a second receipt', function () {
    [$request, , , $admin] = inTransitOrder();

    $component = Livewire::actingAs($admin)->test(RequestDetail::class, ['partRequest' => $request]);
    receiveAction()->execute($request); // e.g. another admin, in another tab

    $component->call('markReceivedAtWarehouse')
        ->assertDispatched('toast', type: 'error')
        ->assertDontSee(__('admin.request_detail.warehouse_receive_button'));

    expect(Activity::query()->where('event', 'received_at_warehouse')->count())->toBe(1);
});

it('lets the admin download the vendor\'s invoice', function () {
    [$request, , , $admin] = inTransitOrder();

    $this->actingAs($admin)->get(route('admin.requests.vendor-invoice', $request))
        ->assertOk()
        ->assertDownload("{$request->request_code}-vendor-invoice.pdf");
});

// --- what the other two parties see --------------------------------------------------

it('shows the vendor "Received by Heiwa / 入荷済み" once received', function () {
    [$request, $vendorUser] = inTransitOrder();
    receiveAction()->execute($request);

    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertSee(__('vendor.request_response.ship.received_badge'))
        ->assertSee(__('vendor.request_response.ship.received_heading'))
        ->assertSee(__('vendor.request_response.ship.received_at_label'));

    expect(__('vendor.request_response.ship.received_badge', [], 'ja'))->toBe('入荷済み')
        ->and(__('statuses.vendor.at_warehouse', [], 'ja'))->toBe('入荷済み');
});

it('keeps the buyer on "Preparing", with no vendor leg details', function () {
    [$request] = inTransitOrder();
    $request = receiveAction()->execute($request);

    $this->actingAs($request->buyer->user)->get(route('buyer.requests.show', $request))
        ->assertOk()
        ->assertSee(__('statuses.buyer.at_warehouse'))
        ->assertDontSee('YM-4455-6677')
        ->assertDontSee(__('carriers.yamato'))
        ->assertDontSee(__('admin.request_detail.warehouse_received_section'))
        ->assertDontSee($request->confirmedVendor->company_name);

    expect(__('statuses.buyer.at_warehouse'))->toBe('Preparing');
});

it('never shows the vendor any buyer field after receipt', function () {
    [$request, $vendorUser] = inTransitOrder();
    receiveAction()->execute($request);

    $component = Livewire::actingAs($vendorUser)->test(RequestResponse::class, ['partRequest' => $request]);
    $out = $component->html().json_encode($component->snapshot);

    foreach (['Secret Buyer Co', 'Buyer Recipient Person', '42 Buyer Street'] as $secret) {
        expect($out)->not->toContain($secret);
    }
});
