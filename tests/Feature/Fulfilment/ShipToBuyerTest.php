<?php

use App\Actions\MarkReceivedAtWarehouseAction;
use App\Actions\MarkVendorShippedAction;
use App\Actions\ShipToBuyerAction;
use App\Enums\DeliveryMethod;
use App\Enums\RequestStatus;
use App\Enums\ShippingMethod;
use App\Exceptions\ShipToBuyerNotAllowedException;
use App\Livewire\Admin\RequestDetail;
use App\Models\PartRequest;
use App\Models\User;
use App\Notifications\OrderShippedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// Stage 4 of fulfilment (docs/prototype/fulfillment_shipment_spec.md §5/§7/
// §8): the admin ships the part from the warehouse to the buyer, and the
// buyer is emailed the carrier and tracking number -- nothing about the
// vendor leg.

beforeEach(function () {
    config(['filesystems.default' => 's3']);
    Storage::fake('s3');
});

/**
 * A vendor order that has been through Leg 1 (shipped by the vendor with an
 * invoice, received at the warehouse), paid with the given method.
 *
 * @return array{0: PartRequest, 1: User}
 */
function warehouseOrder(?ShippingMethod $method = ShippingMethod::Dhl): array
{
    $admin = User::factory()->admin()->create();
    [$request, $vendorUser] = confirmedOrderWithTwoVendors(DeliveryMethod::Deliver);
    $request->update(['shipping_method' => $method, 'shipping_fee' => $method ? 15_000 : null, 'is_free' => $method === null]);
    // A real confirmed payment always has paid_at (the admin page prints it).
    $request->payments()->update(['paid_at' => now()]);

    $request = app(MarkVendorShippedAction::class)->execute(
        $request->fresh(), $vendorUser->vendorProfile, false, 'sagawa', 'VENDOR-LEG-1111',
        UploadedFile::fake()->create('invoice.pdf', 200, 'application/pdf'),
    );
    $request = app(MarkReceivedAtWarehouseAction::class)->execute($request);

    return [$request, $admin];
}

function shipToBuyer(): ShipToBuyerAction
{
    return app(ShipToBuyerAction::class);
}

// --- the action ---------------------------------------------------------------

it('ships from at_warehouse, records the carrier and tracking, and notifies the buyer', function () {
    [$request] = warehouseOrder();
    Notification::fake();
    $this->freezeTime();

    $result = shipToBuyer()->execute($request, 'dhl_express', ' 1234567890 ');

    expect($result->status)->toBe(RequestStatus::Shipped)
        ->and($result->shipped_to_buyer_at->toDateTimeString())->toBe(now()->toDateTimeString())
        ->and($result->buyer_carrier)->toBe('dhl_express')
        ->and($result->buyer_tracking)->toBe('1234567890');

    $activity = Activity::query()->where('event', 'shipped_to_buyer')->sole();
    expect($activity->subject_id)->toBe($request->id)
        ->and($activity->properties['tracking'])->toBe('1234567890');

    Notification::assertSentTo($request->buyer->user, OrderShippedNotification::class,
        fn ($n, array $channels) => $channels === ['database', 'mail']);
    Notification::assertCount(1);
});

it('refuses any status but at_warehouse, a second submit included, and tells no one', function (RequestStatus $status) {
    $request = PartRequest::factory()->create(['status' => $status]);
    Notification::fake();

    expect(fn () => shipToBuyer()->execute($request, 'ems', 'EE123'))->toThrow(ShipToBuyerNotAllowedException::class);

    expect($request->fresh()->status)->toBe($status)
        ->and($request->fresh()->shipped_to_buyer_at)->toBeNull()
        ->and($request->fresh()->buyer_tracking)->toBeNull();
    Notification::assertNothingSent();
})->with([
    RequestStatus::OrderedToVendor,
    RequestStatus::InTransitToUs,
    RequestStatus::Shipped,
    RequestStatus::Received,
]);

it('refuses a second shipment of the same order', function () {
    [$request] = warehouseOrder();
    shipToBuyer()->execute($request, 'ems', 'FIRST');

    expect(fn () => shipToBuyer()->execute($request, 'fedex', 'SECOND'))->toThrow(ShipToBuyerNotAllowedException::class);

    expect($request->fresh()->buyer_tracking)->toBe('FIRST')
        ->and(Activity::query()->where('event', 'shipped_to_buyer')->count())->toBe(1);
});

it('requires both a carrier and a tracking number', function (string $carrier, string $tracking) {
    [$request] = warehouseOrder();

    expect(fn () => shipToBuyer()->execute($request, $carrier, $tracking))->toThrow(ShipToBuyerNotAllowedException::class);

    expect($request->fresh()->status)->toBe(RequestStatus::AtWarehouse);
})->with([
    'no carrier' => ['', 'T-1'],
    'blank tracking' => ['ems', '   '],
]);

it('lets only an admin ship to the buyer', function () {
    [$request] = warehouseOrder();
    $buyerUser = $request->buyer->user;
    $vendorUser = $request->confirmedVendor->user;

    expect(User::factory()->admin()->create()->can('shipToBuyer', $request))->toBeTrue()
        ->and($buyerUser->can('shipToBuyer', $request))->toBeFalse()
        ->and($vendorUser->can('shipToBuyer', $request))->toBeFalse();

    $this->actingAs($buyerUser)->get(route('admin.requests.show', $request))->assertForbidden();
    $this->actingAs($vendorUser)->get(route('admin.requests.show', $request))->assertForbidden();
});

// --- the admin screen ---------------------------------------------------------------

it('pre-selects the carrier from the method the buyer paid for, and shows what they paid', function (?ShippingMethod $method, string $expectedCarrier, string $paidText) {
    [$request, $admin] = warehouseOrder($method);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSet('buyerCarrier', $expectedCarrier)
        ->assertSee(__('admin.request_detail.ship_to_buyer_section'))
        ->assertSee(__('admin.request_detail.ship_to_buyer_button'))
        ->assertSee($paidText);
})->with([
    'DHL -> DHL Express' => [ShippingMethod::Dhl, 'dhl_express', 'DHL Express'],
    'Regular -> EMS' => [ShippingMethod::Standard, 'ems', 'Regular shipping'],
    'free order -> none' => [null, '', 'Free order -- no shipping charged'],
]);

it('pre-selects the carrier as soon as the part is received on the same page', function () {
    $admin = User::factory()->admin()->create();
    [$request, $vendorUser] = confirmedOrderWithTwoVendors(DeliveryMethod::Deliver);
    $request->update(['shipping_method' => ShippingMethod::Standard]);
    $request->payments()->update(['paid_at' => now()]);
    $request = app(MarkVendorShippedAction::class)->execute($request->fresh(), $vendorUser->vendorProfile, false, 'yamato', 'Y-1');

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSet('buyerCarrier', '')
        ->call('markReceivedAtWarehouse')
        ->assertSet('buyerCarrier', 'ems')
        ->assertSee(__('admin.request_detail.ship_to_buyer_section'));
});

it('lets the admin change the carrier and ship, then shows the shipment record', function () {
    [$request, $admin] = warehouseOrder(ShippingMethod::Dhl);
    Notification::fake();

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->set('buyerCarrier', 'fedex')
        ->set('buyerTracking', 'FX-998877')
        ->call('shipToBuyer')
        ->assertHasNoErrors()
        ->assertDispatched('toast', type: 'success')
        ->assertSee(__('admin.request_detail.shipped_to_buyer_section'))
        ->assertSee('FedEx')
        ->assertSee('FX-998877')
        ->assertDontSee(__('admin.request_detail.ship_to_buyer_button'));

    $request->refresh();
    expect($request->status)->toBe(RequestStatus::Shipped)
        ->and($request->buyer_carrier)->toBe('fedex');
    Notification::assertSentTo($request->buyer->user, OrderShippedNotification::class);
});

it('stores a typed carrier name for "Other"', function () {
    [$request, $admin] = warehouseOrder();

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->set('buyerCarrier', 'other')
        ->assertSee(__('admin.request_detail.ship_to_buyer_carrier_other_label'))
        ->set('buyerCarrierOther', 'Nippon Express Air')
        ->set('buyerTracking', 'NX-1')
        ->call('shipToBuyer')
        ->assertHasNoErrors()
        ->assertSee('Nippon Express Air');

    expect($request->fresh()->buyer_carrier)->toBe('Nippon Express Air');
});

it('validates the ship-to-buyer form', function (array $fields, array $errors) {
    [$request, $admin] = warehouseOrder();

    $component = Livewire::actingAs($admin)->test(RequestDetail::class, ['partRequest' => $request]);
    foreach ($fields as $name => $value) {
        $component->set($name, $value);
    }
    $component->call('shipToBuyer')->assertHasErrors($errors);

    expect($request->fresh()->status)->toBe(RequestStatus::AtWarehouse);
})->with([
    'no tracking' => [['buyerCarrier' => 'ems'], ['buyerTracking' => 'required']],
    'no carrier' => [['buyerCarrier' => '', 'buyerTracking' => 'T-1'], ['buyerCarrier' => 'required']],
    'a domestic carrier key' => [['buyerCarrier' => 'yamato', 'buyerTracking' => 'T-1'], ['buyerCarrier' => 'in']],
    'Other without a name' => [['buyerCarrier' => 'other', 'buyerTracking' => 'T-1'], ['buyerCarrierOther' => 'required']],
]);

it('does not offer the form before the part is at the warehouse', function () {
    [$request] = confirmedOrderWithTwoVendors();
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertDontSee(__('admin.request_detail.ship_to_buyer_section'))
        ->assertDontSee(__('admin.request_detail.ship_to_buyer_button'));
});

it('turns a stale click into an error toast, not a second shipment', function () {
    [$request, $admin] = warehouseOrder();
    Notification::fake();

    $component = Livewire::actingAs($admin)->test(RequestDetail::class, ['partRequest' => $request]);
    shipToBuyer()->execute($request, 'ems', 'OTHER-TAB'); // another admin, another tab

    $component->set('buyerTracking', 'SECOND')
        ->call('shipToBuyer')
        ->assertDispatched('toast', type: 'error')
        ->assertSee('OTHER-TAB');

    expect($request->fresh()->buyer_tracking)->toBe('OTHER-TAB');
    Notification::assertSentToTimes($request->buyer->user, OrderShippedNotification::class, 1);
});

// --- the buyer notification -----------------------------------------------------------

it('emails the buyer a "Shipped" status box with the carrier and the tracking number in mono', function () {
    [$request] = warehouseOrder(ShippingMethod::Dhl);
    $request = shipToBuyer()->execute($request, 'dhl_express', 'DHL-5566778899');
    $buyerUser = $request->buyer->user;
    $notification = new OrderShippedNotification($request);

    $mail = $notification->toMail($buyerUser);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe("Your order {$request->request_code} has shipped")
        ->and($html)->toContain('class="panel"')
        ->and($html)->toContain(__('notifications.mail.order_shipped.status'))
        ->and($html)->toContain('class="table"')
        ->and($html)->toContain('DHL Express')
        ->and($html)->toMatch('#<code[^>]*>DHL-5566778899</code>#')
        ->and($html)->toContain(e($request->part_name))
        ->and($html)->not->toContain('notifications.')
        ->and($mail->actionUrl)->toBe(route('buyer.requests.show', $request->id));

    $data = $notification->toArray($buyerUser);
    expect(__('notifications.types.'.$data['type'], $data))
        ->toBe("Your order {$request->request_code} has shipped -- DHL Express · DHL-5566778899.");
});

it('labels a typed "Other" carrier as typed in the email', function () {
    [$request] = warehouseOrder();
    $request = shipToBuyer()->execute($request, 'Nippon Express Air', 'NX-1');

    $html = (string) (new OrderShippedNotification($request))->toMail($request->buyer->user)->render();

    expect($html)->toContain('Nippon Express Air');
});

// --- isolation (CLAUDE.md §4) --------------------------------------------------------

it('never tells the buyer about the vendor, the cost or the invoice', function () {
    [$request] = warehouseOrder();
    $request = shipToBuyer()->execute($request, 'ems', 'EMS-JP-1');
    $buyerUser = $request->buyer->user;
    $notification = new OrderShippedNotification($request);
    $vendor = $request->confirmedVendor;
    $cost = $request->selectedResponse->cost_price;

    $data = $notification->toArray($buyerUser);
    $html = (string) $notification->toMail($buyerUser)->render();
    $out = $html.json_encode($data);

    expect(array_keys($data))->toBe(['type', 'request_id', 'request_code', 'part_name', 'carrier', 'tracking', 'url']);
    foreach ([$vendor->company_name, $vendor->contact_person, 'VENDOR-LEG-1111', 'Sagawa', 'vendor-invoices', 'invoice', number_format($cost), '¥'] as $forbidden) {
        expect($out)->not->toContain($forbidden);
    }
});

it('keeps the vendor leg off the buyer\'s request page after shipping', function () {
    [$request] = warehouseOrder();
    $request = shipToBuyer()->execute($request, 'ems', 'EMS-JP-1');

    $this->actingAs($request->buyer->user)->get(route('buyer.requests.show', $request))
        ->assertOk()
        ->assertDontSee('VENDOR-LEG-1111')
        ->assertDontSee($request->confirmedVendor->company_name)
        ->assertDontSee(route('admin.requests.vendor-invoice', $request));
});
