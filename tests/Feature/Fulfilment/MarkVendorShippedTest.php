<?php

use App\Actions\MarkVendorShippedAction;
use App\Enums\DeliveryMethod;
use App\Enums\RequestStatus;
use App\Exceptions\VendorShipmentNotAllowedException;
use App\Livewire\Vendor\RequestResponse;
use App\Models\BuyerProfile;
use App\Models\PartRequest;
use App\Models\User;
use App\Models\VendorProfile;
use App\Notifications\VendorShippedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// Leg 1 of fulfilment (docs/prototype/fulfillment_shipment_spec.md §5-§8):
// the confirmed vendor marks the part shipped or handed over, optionally
// with an invoice, and every admin is told.

beforeEach(function () {
    // Pin the disk regardless of the developer's own FILESYSTEM_DISK
    // (CONVENTIONS.md "Local dev without S3"): the invoice goes to the
    // default, private disk -- S3 in production.
    config(['filesystems.default' => 's3']);
    Storage::fake('s3');
    Storage::fake('public');
});

/**
 * An order confirmed to a vendor with the given delivery method, plus an
 * admin to notify. Buyer fields are filled with recognisable values so the
 * isolation checks can look for them.
 *
 * @return array{0: PartRequest, 1: User, 2: User, 3: User}
 */
function shippableOrder(DeliveryMethod $method = DeliveryMethod::Deliver): array
{
    $admin = User::factory()->admin()->create();
    [$request, $vendorUser, $otherVendorUser] = confirmedOrderWithTwoVendors($method);

    return [$request, $vendorUser, $otherVendorUser, $admin];
}

function shipAction(): MarkVendorShippedAction
{
    return app(MarkVendorShippedAction::class);
}

// --- the action ---------------------------------------------------------------

it('lets the confirmed vendor mark the part shipped with a carrier and tracking number', function () {
    [$request, $vendorUser, , $admin] = shippableOrder(DeliveryMethod::Deliver);
    Notification::fake();

    $this->freezeTime();
    $result = shipAction()->execute($request, $vendorUser->vendorProfile, handedOver: false, carrier: 'yamato', tracking: '1234-5678-9012');

    expect($result->status)->toBe(RequestStatus::InTransitToUs)
        ->and($result->vendor_shipped_at->toDateTimeString())->toBe(now()->toDateTimeString())
        ->and($result->vendor_carrier)->toBe('yamato')
        ->and($result->vendor_tracking)->toBe('1234-5678-9012')
        ->and($result->vendor_invoice_path)->toBeNull();

    $activity = Activity::query()->where('event', 'vendor_shipped')->sole();
    expect($activity->subject_id)->toBe($request->id)
        ->and($activity->properties['handed_over'])->toBeFalse()
        ->and($activity->properties['tracking'])->toBe('1234-5678-9012');

    Notification::assertSentTo($admin, VendorShippedNotification::class);
});

it('lets a carry vendor record a hand-over with no carrier or tracking', function () {
    [$request, $vendorUser, , $admin] = shippableOrder(DeliveryMethod::Carry);
    Notification::fake();

    $result = shipAction()->execute($request, $vendorUser->vendorProfile, handedOver: true, carrier: 'yamato', tracking: 'ignored');

    expect($result->status)->toBe(RequestStatus::InTransitToUs)
        ->and($result->vendor_shipped_at)->not->toBeNull()
        ->and($result->vendor_carrier)->toBeNull()
        ->and($result->vendor_tracking)->toBeNull();

    Notification::assertSentTo($admin, VendorShippedNotification::class);
});

it('lets a "both" vendor choose either hand-over or shipping per order', function (bool $handedOver) {
    [$request, $vendorUser] = shippableOrder(DeliveryMethod::Both);

    $result = shipAction()->execute($request, $vendorUser->vendorProfile, $handedOver, 'sagawa', 'S-1');

    expect($result->status)->toBe(RequestStatus::InTransitToUs)
        ->and($result->vendor_tracking)->toBe($handedOver ? null : 'S-1');
})->with(['hand-over' => true, 'ship' => false]);

it('refuses a hand-over the vendor\'s delivery method does not allow, and the reverse', function (DeliveryMethod $method, bool $handedOver) {
    [$request, $vendorUser] = shippableOrder($method);

    expect(fn () => shipAction()->execute($request, $vendorUser->vendorProfile, $handedOver, 'yamato', 'T-1'))
        ->toThrow(VendorShipmentNotAllowedException::class);

    expect($request->fresh()->status)->toBe(RequestStatus::OrderedToVendor)
        ->and($request->fresh()->vendor_shipped_at)->toBeNull();
})->with([
    'carry vendor shipping' => [DeliveryMethod::Carry, false],
    'deliver vendor handing over' => [DeliveryMethod::Deliver, true],
]);

it('requires both a carrier and a tracking number to ship', function (?string $carrier, ?string $tracking) {
    [$request, $vendorUser] = shippableOrder(DeliveryMethod::Deliver);

    expect(fn () => shipAction()->execute($request, $vendorUser->vendorProfile, false, $carrier, $tracking))
        ->toThrow(VendorShipmentNotAllowedException::class);

    expect($request->fresh()->status)->toBe(RequestStatus::OrderedToVendor);
})->with([
    'no carrier' => [null, 'T-1'],
    'no tracking' => ['yamato', '  '],
]);

it('refuses a vendor the order was not confirmed to', function () {
    [$request, , $otherVendorUser] = shippableOrder();

    expect(fn () => shipAction()->execute($request, $otherVendorUser->vendorProfile, false, 'yamato', 'T-1'))
        ->toThrow(VendorShipmentNotAllowedException::class);

    expect($request->fresh()->status)->toBe(RequestStatus::OrderedToVendor);
});

it('refuses a URL-sourced request -- there is no vendor leg', function () {
    $vendor = VendorProfile::factory()->create(['delivery_method' => DeliveryMethod::Deliver]);
    $request = PartRequest::factory()->create([
        'status' => RequestStatus::OrderedToVendor,
        'is_url_sourced' => true,
        // Not a real state, but proves the URL check doesn't depend on it.
        'confirmed_vendor_id' => $vendor->id,
    ]);

    expect(fn () => shipAction()->execute($request, $vendor, false, 'yamato', 'T-1'))
        ->toThrow(VendorShipmentNotAllowedException::class);

    expect($request->fresh()->status)->toBe(RequestStatus::OrderedToVendor);
});

it('refuses a second submit once the part is shipped, and any status but ordered_to_vendor', function (RequestStatus $status) {
    [$request, $vendorUser] = shippableOrder();
    $request->update(['status' => $status]);
    Notification::fake();

    expect(fn () => shipAction()->execute($request->fresh(), $vendorUser->vendorProfile, false, 'yamato', 'T-1'))
        ->toThrow(VendorShipmentNotAllowedException::class);

    Notification::assertNothingSent();
})->with([RequestStatus::Paid, RequestStatus::InTransitToUs, RequestStatus::AtWarehouse, RequestStatus::Shipped]);

// --- the invoice ---------------------------------------------------------------

it('stores the invoice on the private default disk under vendor-invoices/, never the public disk', function () {
    [$request, $vendorUser] = shippableOrder();

    $result = shipAction()->execute($request, $vendorUser->vendorProfile, false, 'yamato', 'T-1',
        UploadedFile::fake()->create('invoice.pdf', 200, 'application/pdf'));

    expect($result->vendor_invoice_path)->toStartWith('vendor-invoices/');
    Storage::disk('s3')->assertExists($result->vendor_invoice_path);
    Storage::disk('public')->assertMissing($result->vendor_invoice_path);
});

it('leaves no invoice file behind when the shipment is refused', function () {
    [$request, $vendorUser] = shippableOrder();
    $request->update(['status' => RequestStatus::InTransitToUs]);

    expect(fn () => shipAction()->execute($request->fresh(), $vendorUser->vendorProfile, false, 'yamato', 'T-1',
        UploadedFile::fake()->create('invoice.pdf', 200, 'application/pdf')))
        ->toThrow(VendorShipmentNotAllowedException::class);

    expect(Storage::disk('s3')->allFiles('vendor-invoices'))->toBe([]);
});

it('serves the invoice only to the admin and the confirmed vendor', function () {
    [$request, $vendorUser, $otherVendorUser, $admin] = shippableOrder();
    $request = shipAction()->execute($request, $vendorUser->vendorProfile, false, 'yamato', 'T-1',
        UploadedFile::fake()->create('invoice.pdf', 200, 'application/pdf'));
    $buyerUser = $request->buyer->user;

    $this->actingAs($vendorUser)->get(route('vendor.inbox.invoice', $request))->assertOk()->assertDownload();
    $this->actingAs($admin)->get(route('admin.requests.vendor-invoice', $request))->assertOk()->assertDownload();

    $this->actingAs($otherVendorUser)->get(route('vendor.inbox.invoice', $request))->assertForbidden();
    $this->actingAs($buyerUser)->get(route('vendor.inbox.invoice', $request))->assertForbidden();
    $this->actingAs($buyerUser)->get(route('admin.requests.vendor-invoice', $request))->assertForbidden();
});

it('needs a login to download an invoice', function () {
    [$request, $vendorUser] = shippableOrder();
    $request = shipAction()->execute($request, $vendorUser->vendorProfile, false, 'yamato', 'T-1',
        UploadedFile::fake()->create('invoice.pdf', 200, 'application/pdf'));

    $this->get(route('vendor.inbox.invoice', $request))->assertRedirect(route('login'));
});

it('answers 404 when no invoice was uploaded', function () {
    [$request, $vendorUser] = shippableOrder();
    $request = shipAction()->execute($request, $vendorUser->vendorProfile, false, 'yamato', 'T-1');

    $this->actingAs($vendorUser)->get(route('vendor.inbox.invoice', $request))->assertNotFound();
});

// --- the vendor screen -----------------------------------------------------------

it('shows the confirmed vendor the mark-shipped form while the order waits on them', function () {
    [$request, $vendorUser] = shippableOrder(DeliveryMethod::Deliver);

    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertSee(__('vendor.request_response.ship.form_heading'))
        ->assertSee(__('carriers.yamato'))
        ->assertSee(__('vendor.request_response.ship.submit_ship'))
        // deliver-only: no hand-over choice to make.
        ->assertDontSee(__('vendor.request_response.ship.mode_handover'));
});

it('lets the vendor submit the ship form with an invoice, then shows the read-only summary', function () {
    [$request, $vendorUser, , $admin] = shippableOrder(DeliveryMethod::Deliver);
    Notification::fake();

    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->set('vendor_carrier', 'yamato')
        ->set('vendor_tracking', '4455-6677')
        ->set('vendor_invoice', UploadedFile::fake()->create('invoice.pdf', 300, 'application/pdf'))
        ->call('markShipped')
        ->assertHasNoErrors()
        ->assertDispatched('toast', type: 'success')
        ->assertSee(__('vendor.request_response.ship.shipped_heading'))
        ->assertSee(__('carriers.yamato'))
        ->assertSee('4455-6677')
        ->assertSee(route('vendor.inbox.invoice', $request))
        ->assertDontSee(__('vendor.request_response.ship.form_heading'));

    $request->refresh();
    expect($request->status)->toBe(RequestStatus::InTransitToUs)
        ->and($request->vendor_invoice_path)->toStartWith('vendor-invoices/');
    Storage::disk('s3')->assertExists($request->vendor_invoice_path);
    Notification::assertSentTo($admin, VendorShippedNotification::class);
});

it('stores a typed carrier name when the vendor picks "Other"', function () {
    [$request, $vendorUser] = shippableOrder(DeliveryMethod::Deliver);

    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->set('vendor_carrier', 'other')
        ->set('vendor_carrier_other', 'Fukuyama Transporting')
        ->set('vendor_tracking', 'F-99')
        ->call('markShipped')
        ->assertHasNoErrors()
        ->assertSee('Fukuyama Transporting');

    expect($request->fresh()->vendor_carrier)->toBe('Fukuyama Transporting');
});

it('lets a carry vendor record a hand-over without carrier fields', function () {
    [$request, $vendorUser] = shippableOrder(DeliveryMethod::Carry);

    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertSet('ship_mode', 'handover')
        ->assertDontSee(__('vendor.request_response.ship.tracking_label'))
        ->assertSee(__('vendor.request_response.ship.submit_handover'))
        ->call('markShipped')
        ->assertHasNoErrors()
        ->assertSee(__('vendor.request_response.ship.handed_over_heading'));

    $request->refresh();
    expect($request->status)->toBe(RequestStatus::InTransitToUs)
        ->and($request->vendor_carrier)->toBeNull()
        ->and($request->vendor_tracking)->toBeNull();
});

it('asks a "both" vendor to choose, then shows the carrier fields only for shipping', function () {
    [$request, $vendorUser] = shippableOrder(DeliveryMethod::Both);

    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertSee(__('vendor.request_response.ship.mode_handover'))
        ->assertSee(__('vendor.request_response.ship.mode_ship'))
        ->call('markShipped')
        ->assertHasErrors(['ship_mode' => 'required'])
        ->set('ship_mode', 'ship')
        ->assertSee(__('vendor.request_response.ship.tracking_label'));

    expect($request->fresh()->status)->toBe(RequestStatus::OrderedToVendor);
});

it('validates the ship form', function (array $fields, array $errors) {
    [$request, $vendorUser] = shippableOrder(DeliveryMethod::Deliver);

    $component = Livewire::actingAs($vendorUser)->test(RequestResponse::class, ['partRequest' => $request]);
    foreach ($fields as $name => $value) {
        $component->set($name, $value);
    }
    $component->call('markShipped')->assertHasErrors($errors);

    expect($request->fresh()->status)->toBe(RequestStatus::OrderedToVendor);
})->with([
    'no carrier or tracking' => [[], ['vendor_carrier' => 'required', 'vendor_tracking' => 'required']],
    'unknown carrier key' => [['vendor_carrier' => 'kuroneko-express', 'vendor_tracking' => 'T-1'], ['vendor_carrier' => 'in']],
    'Other without a name' => [['vendor_carrier' => 'other', 'vendor_tracking' => 'T-1'], ['vendor_carrier_other' => 'required']],
    'a hand-over a deliver vendor can\'t do' => [['ship_mode' => 'handover'], ['ship_mode' => 'in']],
    'invoice of the wrong type' => [
        ['vendor_carrier' => 'yamato', 'vendor_tracking' => 'T-1', 'vendor_invoice' => UploadedFile::fake()->create('invoice.exe', 10, 'application/octet-stream')],
        ['vendor_invoice' => 'mimes'],
    ],
    'invoice over 10 MB' => [
        ['vendor_carrier' => 'yamato', 'vendor_tracking' => 'T-1', 'vendor_invoice' => UploadedFile::fake()->create('invoice.pdf', 10241, 'application/pdf')],
        ['vendor_invoice' => 'max'],
    ],
]);

it('forbids another invited vendor from marking the order shipped', function () {
    [$request, , $otherVendorUser] = shippableOrder();

    Livewire::actingAs($otherVendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertDontSee(__('vendor.request_response.ship.form_heading'))
        ->set('vendor_carrier', 'yamato')
        ->set('vendor_tracking', 'T-1')
        ->call('markShipped')
        ->assertForbidden();

    expect($request->fresh()->status)->toBe(RequestStatus::OrderedToVendor);
});

it('shows "received by Heiwa" once the admin has received the part', function () {
    [$request, $vendorUser] = shippableOrder();
    $request = shipAction()->execute($request, $vendorUser->vendorProfile, false, 'yamato', 'T-1');
    $request->update(['status' => RequestStatus::AtWarehouse, 'received_at_warehouse_at' => now()]);

    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertSee(__('vendor.request_response.ship.received_heading'))
        ->assertSee(__('vendor.request_response.ship.received_at_label'))
        ->assertDontSee(__('vendor.request_response.ship.form_heading'));
});

// --- the admin notification ---------------------------------------------------------

it('tells the admin the carrier and tracking number in the bell line and the email', function () {
    [$request, $vendorUser, , $admin] = shippableOrder();
    $request = shipAction()->execute($request, $vendorUser->vendorProfile, false, 'yamato', 'T-777');
    $notification = new VendorShippedNotification($request);

    $data = $notification->toArray($admin);
    $bell = __('notifications.types.'.$data['type'], $data);
    $mail = $notification->toMail($admin);
    $text = $mail->subject.' '.implode(' ', $mail->introLines).' '.implode(' ', $mail->outroLines);

    expect($data['type'])->toBe('vendor_shipped')
        ->and($bell)->toBe("Part shipped to you — {$request->request_code} (Yamato (ヤマト運輸) · T-777).")
        ->and($text)->toContain('T-777')
        ->and($text)->toContain('Yamato (ヤマト運輸)')
        ->and($text)->toContain(__('notifications.vendor_invoice.none'))
        ->and($text)->not->toContain('notifications.')
        ->and($mail->actionUrl)->toBe(route('admin.requests.show', $request->id));
});

it('words a hand-over notification without carrier or tracking', function () {
    [$request, $vendorUser, , $admin] = shippableOrder(DeliveryMethod::Carry);
    $request = shipAction()->execute($request, $vendorUser->vendorProfile, true);
    $notification = new VendorShippedNotification($request);

    $data = $notification->toArray($admin);
    $mail = $notification->toMail($admin);
    $text = $mail->subject.' '.implode(' ', $mail->introLines).' '.__('notifications.types.'.$data['type'], $data);

    expect($data['type'])->toBe('vendor_handed_over')
        ->and($text)->toContain($vendorUser->vendorProfile->company_name)
        ->and($text)->not->toContain('notifications.')
        ->and($text)->not->toMatch('/(?<!\w):[a-z_]+/');
});

it('writes one in-app notification per admin and sends the email', function () {
    [$request, $vendorUser, , $admin] = shippableOrder();
    $secondAdmin = User::factory()->admin()->create();
    Notification::fake();

    shipAction()->execute($request, $vendorUser->vendorProfile, false, 'yamato', 'T-1');

    Notification::assertSentToTimes($admin, VendorShippedNotification::class, 1);
    Notification::assertSentToTimes($secondAdmin, VendorShippedNotification::class, 1);
    Notification::assertNotSentTo($vendorUser, VendorShippedNotification::class);
    Notification::assertSentTo($admin, VendorShippedNotification::class,
        fn ($n, array $channels) => $channels === ['database', 'mail']);
});

// --- isolation (CLAUDE.md §4) --------------------------------------------------------

it('never shows the vendor any buyer field, before or after shipping', function () {
    [$request, $vendorUser] = shippableOrder();
    $buyerSecrets = ['Secret Buyer Co', 'Buyer Recipient Person', '42 Buyer Street'];

    $component = Livewire::actingAs($vendorUser)->test(RequestResponse::class, ['partRequest' => $request]);
    $before = $component->html().json_encode($component->snapshot);

    $component->set('vendor_carrier', 'yamato')->set('vendor_tracking', 'T-1')->call('markShipped');
    $after = $component->html().json_encode($component->snapshot);

    foreach ($buyerSecrets as $secret) {
        expect($before)->not->toContain($secret)
            ->and($after)->not->toContain($secret);
    }
    expect($after)->not->toContain('buyer_id');
});

it('carries no buyer field in the admin notification', function () {
    [$request, $vendorUser, , $admin] = shippableOrder();
    $request = shipAction()->execute($request, $vendorUser->vendorProfile, false, 'yamato', 'T-1');
    $notification = new VendorShippedNotification($request);

    $data = $notification->toArray($admin);

    expect(array_keys($data))->toBe(['type', 'request_id', 'request_code', 'vendor_company_name', 'carrier', 'tracking', 'url']);
});

it('never shows the vendor\'s shipment or invoice to the buyer', function () {
    [$request, $vendorUser] = shippableOrder();
    $request = shipAction()->execute($request, $vendorUser->vendorProfile, false, 'yamato', 'TRACK-LEG1',
        UploadedFile::fake()->create('invoice.pdf', 200, 'application/pdf'));
    $buyerUser = BuyerProfile::find($request->buyer_id)->user;

    $this->actingAs($buyerUser)->get(route('buyer.requests.show', $request))
        ->assertOk()
        ->assertDontSee('TRACK-LEG1')
        ->assertDontSee(__('carriers.yamato'))
        ->assertDontSee('vendor-invoices/')
        ->assertDontSee(route('vendor.inbox.invoice', $request));
});
