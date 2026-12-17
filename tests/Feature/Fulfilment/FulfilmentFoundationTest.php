<?php

use App\Enums\RequestStatus;
use App\Livewire\Admin\RequestBoard;
use App\Livewire\Admin\RequestDetail as AdminRequestDetail;
use App\Livewire\Buyer\RequestDetail as BuyerRequestDetail;
use App\Models\PartRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Lang;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Phase 5 fulfilment, stage 1 (docs/prototype/fulfillment_shipment_spec.md):
// the two new statuses, per-audience labels (each party sees only its own
// leg), the carriers config, and the existing screens' handling of the new
// statuses. No actions exist yet -- statuses are set directly here.

function fulfilmentPill(RequestStatus $status, string $audience, ?string $locale = null): string
{
    return trim(Blade::render(
        '<x-ui.status-pill :status="$status" :audience="$audience" :locale="$locale" />',
        ['status' => $status, 'audience' => $audience, 'locale' => $locale],
    ));
}

it('shows the buyer only Preparing -> Shipped -> Delivered across fulfilment', function (RequestStatus $status, string $expected) {
    expect(fulfilmentPill($status, 'buyer'))->toContain($expected);
})->with([
    'ordered to vendor' => [RequestStatus::OrderedToVendor, 'Preparing'],
    'in transit to us' => [RequestStatus::InTransitToUs, 'Preparing'],
    'at warehouse' => [RequestStatus::AtWarehouse, 'Preparing'],
    'shipped' => [RequestStatus::Shipped, 'Shipped'],
    'received' => [RequestStatus::Received, 'Delivered'],
]);

it('shows the vendor its own leg only: 注文確定 -> 発送済み -> 入荷済み, then nothing', function () {
    expect(fulfilmentPill(RequestStatus::OrderedToVendor, 'vendor', 'ja'))->toContain('注文確定')
        ->and(fulfilmentPill(RequestStatus::InTransitToUs, 'vendor', 'ja'))->toContain('発送済み')
        ->and(fulfilmentPill(RequestStatus::AtWarehouse, 'vendor', 'ja'))->toContain('入荷済み');

    // Leg 2 (Heiwa -> buyer) is never shown to the vendor, in either language.
    foreach ([RequestStatus::Shipped, RequestStatus::Received] as $status) {
        expect(fulfilmentPill($status, 'vendor'))->toBe('')
            ->and(fulfilmentPill($status, 'vendor', 'ja'))->toBe('');
    }
});

it('labels the fulfilment statuses for the admin, with at_warehouse warm (admin must act)', function () {
    expect(fulfilmentPill(RequestStatus::InTransitToUs, 'admin'))->toContain('In transit to us')
        ->and(fulfilmentPill(RequestStatus::AtWarehouse, 'admin'))->toContain(e('At warehouse · ready to ship'))
        ->and(fulfilmentPill(RequestStatus::AtWarehouse, 'admin'))->toContain('#ffe8d9')
        ->and(fulfilmentPill(RequestStatus::Shipped, 'admin'))->toContain('Shipped to buyer')
        ->and(fulfilmentPill(RequestStatus::Received, 'admin'))->toContain('Delivered');
});

it('lists domestic and international carriers, each ending in Other, all labelled', function (string $list) {
    $carriers = config("carriers.{$list}");

    expect($carriers)->toBeArray()->not->toBeEmpty()
        ->and(end($carriers))->toBe('other');

    foreach ($carriers as $key) {
        expect(Lang::has("carriers.{$key}", 'en', false))->toBeTrue("Missing carriers.{$key}");
    }
})->with(['domestic', 'international']);

it('treats both new statuses as paid, and only at_warehouse as needing the admin', function () {
    $inTransit = PartRequest::factory()->create(['status' => RequestStatus::InTransitToUs]);
    $atWarehouse = PartRequest::factory()->create(['status' => RequestStatus::AtWarehouse]);

    expect($inTransit->hasBeenPaid())->toBeTrue()
        ->and($atWarehouse->hasBeenPaid())->toBeTrue()
        ->and($inTransit->needsAdminAction())->toBeFalse()
        ->and($atWarehouse->needsAdminAction())->toBeTrue()
        ->and(PartRequest::query()->needsAdminAction()->pluck('id')->all())->toBe([$atWarehouse->id]);
});

it('groups the vendor leg under the board\'s Order confirmed tab', function () {
    expect(RequestBoard::tabStatuses()['order_confirmed'])
        ->toContain(RequestStatus::InTransitToUs)
        ->toContain(RequestStatus::AtWarehouse)
        ->and(RequestBoard::tabStatuses()['shipped'])->toBe([RequestStatus::Shipped]);
});

it('puts the new steps between Order confirmed and Shipped on the admin stepper', function () {
    $html = Blade::render('<x-admin.request-stepper :status="$status" />', ['status' => RequestStatus::AtWarehouse]);

    $order = ['Order confirmed', 'In transit to us', 'At warehouse', 'Shipped to buyer'];
    $positions = array_map(fn (string $label) => strpos($html, $label), $order);

    expect($positions)->not->toContain(false)
        ->and($positions)->toBe(collect($positions)->sort()->values()->all())
        // The current step is the short label, before " · ".
        ->and($html)->not->toContain('ready to ship');
});

it('marks In transit to us as skipped on a URL-sourced request -- there is no vendor leg', function () {
    $html = Blade::render('<x-admin.request-stepper :status="$status" url-sourced />', ['status' => RequestStatus::AtWarehouse]);

    // Vendor inquiry and In transit to us are both skipped.
    expect(substr_count($html, e(__('admin.request_detail.stepper.skipped_url_sourced'))))->toBe(2);
});

it('renders the existing admin and buyer screens for a request in each new status', function (RequestStatus $status) {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => $status]);

    Livewire::actingAs($admin)->test(RequestBoard::class)
        ->set('tab', 'order_confirmed')
        ->assertOk()
        ->assertSee($request->request_code);

    Livewire::actingAs($admin)->test(AdminRequestDetail::class, ['partRequest' => $request])
        ->assertOk()
        ->assertSee(__('statuses.admin.'.$status->value));

    Livewire::actingAs($request->buyer->user)->test(BuyerRequestDetail::class, ['partRequest' => $request])
        ->assertOk()
        ->assertSee('Preparing')
        ->assertDontSee(__('statuses.admin.'.$status->value));
})->with([RequestStatus::InTransitToUs, RequestStatus::AtWarehouse]);
