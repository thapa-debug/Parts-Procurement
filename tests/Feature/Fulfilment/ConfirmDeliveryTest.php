<?php

use App\Actions\ConfirmDeliveryAction;
use App\Actions\MarkReceivedAtWarehouseAction;
use App\Actions\MarkVendorShippedAction;
use App\Actions\ShipToBuyerAction;
use App\Enums\DeliveryMethod;
use App\Enums\RequestStatus;
use App\Enums\ShippingMethod;
use App\Exceptions\DeliveryConfirmationNotAllowedException;
use App\Livewire\Admin\RequestDetail as AdminRequestDetail;
use App\Livewire\Buyer\RequestDetail as BuyerRequestDetail;
use App\Models\BuyerProfile;
use App\Models\PartRequest;
use App\Models\User;
use App\Notifications\OrderDeliveredNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// Stage 5 of fulfilment (docs/prototype/fulfillment_shipment_spec.md §5/§7/
// §8): the buyer confirms receipt of a shipped order (or an admin marks it
// delivered for them), the request lands on received, and the admins are
// told it is closed.

/**
 * An order shipped to the buyer by EMS, after the full Leg 1.
 *
 * @return array{0: PartRequest, 1: User, 2: User}
 */
function shippedToBuyerOrder(): array
{
    $admin = User::factory()->admin()->create();
    [$request, $vendorUser] = confirmedOrderWithTwoVendors(DeliveryMethod::Deliver);
    $request->update(['shipping_method' => ShippingMethod::Standard, 'shipping_fee' => 8_000]);
    $request->payments()->update(['paid_at' => now()]);

    $request = app(MarkVendorShippedAction::class)->execute($request->fresh(), $vendorUser->vendorProfile, false, 'sagawa', 'VENDOR-LEG-2222');
    $request = app(MarkReceivedAtWarehouseAction::class)->execute($request);
    $request = app(ShipToBuyerAction::class)->execute($request, 'ems', 'EJ123456789JP');

    return [$request, $admin, $vendorUser];
}

function confirmDelivery(): ConfirmDeliveryAction
{
    return app(ConfirmDeliveryAction::class);
}

// --- the action ---------------------------------------------------------------

it('lets the buyer confirm delivery of a shipped order, and tells the admins', function () {
    [$request, $admin] = shippedToBuyerOrder();
    $buyerUser = $request->buyer->user;
    Notification::fake();
    $this->freezeTime();

    $result = confirmDelivery()->execute($request, $buyerUser);

    expect($result->status)->toBe(RequestStatus::Received)
        ->and($result->delivered_at->toDateTimeString())->toBe(now()->toDateTimeString());

    $activity = Activity::query()->where('event', 'delivered')->sole();
    expect($activity->subject_id)->toBe($request->id)
        ->and($activity->properties['confirmed_by'])->toBe('buyer');

    Notification::assertSentTo($admin, OrderDeliveredNotification::class,
        fn ($n, array $channels) => $channels === ['database', 'mail']);
    Notification::assertNotSentTo($buyerUser, OrderDeliveredNotification::class);
});

it('lets an admin mark it delivered as an override', function () {
    [$request, $admin] = shippedToBuyerOrder();
    Notification::fake();

    $result = confirmDelivery()->execute($request, $admin);

    expect($result->status)->toBe(RequestStatus::Received)
        ->and(Activity::query()->where('event', 'delivered')->sole()->properties['confirmed_by'])->toBe('admin');
    Notification::assertSentTo($admin, OrderDeliveredNotification::class);
});

it('refuses any status but shipped, and tells no one', function (RequestStatus $status) {
    $request = PartRequest::factory()->create(['status' => $status]);
    Notification::fake();

    expect(fn () => confirmDelivery()->execute($request, $request->buyer->user))
        ->toThrow(DeliveryConfirmationNotAllowedException::class);

    expect($request->fresh()->status)->toBe($status)
        ->and($request->fresh()->delivered_at)->toBeNull();
    Notification::assertNothingSent();
})->with([
    RequestStatus::Paid,
    RequestStatus::OrderedToVendor,
    RequestStatus::InTransitToUs,
    RequestStatus::AtWarehouse,
    RequestStatus::Received,
]);

it('refuses a second confirmation', function () {
    [$request, $admin] = shippedToBuyerOrder();
    confirmDelivery()->execute($request, $request->buyer->user);

    expect(fn () => confirmDelivery()->execute($request, $admin))
        ->toThrow(DeliveryConfirmationNotAllowedException::class);

    expect(Activity::query()->where('event', 'delivered')->count())->toBe(1);
});

it('lets only the owning buyer or an admin confirm delivery', function () {
    [$request, $admin, $vendorUser] = shippedToBuyerOrder();
    $otherBuyer = BuyerProfile::factory()->create()->user;

    expect($request->buyer->user->can('confirmDelivery', $request))->toBeTrue()
        ->and($admin->can('confirmDelivery', $request))->toBeTrue()
        ->and($otherBuyer->can('confirmDelivery', $request))->toBeFalse()
        ->and($vendorUser->can('confirmDelivery', $request))->toBeFalse();
});

// --- the buyer screen ---------------------------------------------------------------

it('shows the buyer the carrier, tracking number and "Confirm receipt" once shipped', function () {
    [$request] = shippedToBuyerOrder();

    Livewire::actingAs($request->buyer->user)
        ->test(BuyerRequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('buyer.request_detail.delivery_shipped_section'))
        ->assertSee('EMS (Japan Post)')
        ->assertSee('EJ123456789JP')
        ->assertSee(__('buyer.request_detail.delivery_confirm_button'))
        ->assertSee(__('statuses.buyer.shipped'));
});

it('lets the buyer confirm receipt, then shows the delivered state', function () {
    [$request, $admin] = shippedToBuyerOrder();
    Notification::fake();

    Livewire::actingAs($request->buyer->user)
        ->test(BuyerRequestDetail::class, ['partRequest' => $request])
        ->call('confirmDelivery')
        ->assertDispatched('toast', type: 'success')
        ->assertSee(__('buyer.request_detail.delivery_delivered_section'))
        ->assertSee(__('buyer.request_detail.delivery_delivered_at_label'))
        ->assertSee('EJ123456789JP')
        ->assertDontSee(__('buyer.request_detail.delivery_confirm_button'));

    expect($request->fresh()->status)->toBe(RequestStatus::Received);
    Notification::assertSentTo($admin, OrderDeliveredNotification::class);
});

it('turns a stale "Confirm receipt" into an error toast', function () {
    [$request, $admin] = shippedToBuyerOrder();

    $component = Livewire::actingAs($request->buyer->user)->test(BuyerRequestDetail::class, ['partRequest' => $request]);
    confirmDelivery()->execute($request, $admin); // the admin got there first

    $component->call('confirmDelivery')
        ->assertDispatched('toast', type: 'error')
        ->assertSee(__('buyer.request_detail.delivery_delivered_section'));

    expect(Activity::query()->where('event', 'delivered')->count())->toBe(1);
});

it('does not show the delivery card before the order ships', function () {
    [$request] = confirmedOrderWithTwoVendors();

    Livewire::actingAs($request->buyer->user)
        ->test(BuyerRequestDetail::class, ['partRequest' => $request])
        ->assertDontSee(__('buyer.request_detail.delivery_shipped_section'))
        ->assertDontSee(__('buyer.request_detail.delivery_confirm_button'));
});

it('refuses another buyer and the vendor', function () {
    [$request, , $vendorUser] = shippedToBuyerOrder();
    $otherBuyer = BuyerProfile::factory()->create()->user;

    Livewire::actingAs($otherBuyer)->test(BuyerRequestDetail::class, ['partRequest' => $request])->assertForbidden();
    $this->actingAs($vendorUser)->get(route('buyer.requests.show', $request))->assertForbidden();

    expect($request->fresh()->status)->toBe(RequestStatus::Shipped);
});

// --- the admin override ---------------------------------------------------------------

it('lets the admin mark a shipped order delivered from the request page', function () {
    [$request, $admin] = shippedToBuyerOrder();

    Livewire::actingAs($admin)
        ->test(AdminRequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('admin.request_detail.mark_delivered_help'))
        ->call('markDelivered')
        ->assertDispatched('toast', type: 'success')
        ->assertSee(__('admin.request_detail.delivered_at_label'))
        ->assertDontSee(__('admin.request_detail.mark_delivered_button'));

    expect($request->fresh()->status)->toBe(RequestStatus::Received);
});

it('does not offer the override before the order ships', function () {
    [$request] = confirmedOrderWithTwoVendors();

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(AdminRequestDetail::class, ['partRequest' => $request])
        ->assertDontSee(__('admin.request_detail.mark_delivered_button'));
});

// --- the admin notification ---------------------------------------------------------

it('tells the admin "Delivered — REQ-… closed", saying who confirmed it', function (bool $byAdmin, string $lineKey) {
    [$request, $admin] = shippedToBuyerOrder();
    $request = confirmDelivery()->execute($request, $byAdmin ? $admin : $request->buyer->user);
    $notification = new OrderDeliveredNotification($request, $byAdmin);

    $data = $notification->toArray($admin);
    $mail = $notification->toMail($admin);
    $text = implode(' ', $mail->introLines);

    expect(__('notifications.types.'.$data['type'], $data))->toBe("Delivered — {$request->request_code} closed.")
        ->and($mail->subject)->toBe("Delivered — {$request->request_code} closed")
        ->and($text)->toBe(__('notifications.mail.order_delivered.'.$lineKey, [
            'request_code' => $request->request_code,
            'part_name' => $request->part_name,
            'buyer_company_name' => 'Secret Buyer Co',
        ]))
        ->and($text.$mail->subject)->not->toContain('notifications.')
        ->and($data['confirmed_by'])->toBe($byAdmin ? 'admin' : 'buyer')
        ->and($mail->actionUrl)->toBe(route('admin.requests.show', $request->id));
})->with([
    'buyer confirmed' => [false, 'line_buyer'],
    'admin override' => [true, 'line_admin'],
]);

// --- isolation (CLAUDE.md §4) --------------------------------------------------------

it('never shows the buyer the vendor leg, shipped or delivered', function () {
    [$request, $admin] = shippedToBuyerOrder();
    $vendorName = $request->confirmedVendor->company_name;

    foreach ([false, true] as $delivered) {
        if ($delivered) {
            confirmDelivery()->execute($request, $admin);
        }

        $component = Livewire::actingAs($request->buyer->user)->test(BuyerRequestDetail::class, ['partRequest' => $request]);
        $out = $component->html().json_encode($component->snapshot);

        foreach (['VENDOR-LEG-2222', 'Sagawa', $vendorName, 'received_at_warehouse_at', 'vendor_carrier', 'vendor_tracking', 'vendor_invoice_path'] as $forbidden) {
            expect($out)->not->toContain($forbidden);
        }
    }
});
