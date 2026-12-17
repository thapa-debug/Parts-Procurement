<?php

use App\Actions\ConfirmDeliveryAction;
use App\Actions\MarkReceivedAtWarehouseAction;
use App\Actions\MarkVendorShippedAction;
use App\Actions\ShipToBuyerAction;
use App\Enums\DeliveryMethod;
use App\Enums\RequestStatus;
use App\Enums\ShippingMethod;
use App\Livewire\Buyer\RequestDetail;
use App\Models\PartRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// The buyer's paid-status banner follows the order through fulfilment:
// "being prepared" until Heiwa ships it, then "On its way" with the
// buyer's own carrier + tracking, then "Delivered". It never keeps saying
// "being prepared" after the order has shipped, and never shows the
// vendor's leg (the vendor's carrier / tracking into the warehouse).

function bannerHtml(PartRequest $request): string
{
    return Livewire::actingAs($request->buyer->user)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->html();
}

it('reflects each fulfilment stage, from paid to delivered', function () {
    [$request, $vendorUser] = confirmedOrderWithTwoVendors(DeliveryMethod::Deliver);
    $request->update(['shipping_method' => ShippingMethod::Standard, 'shipping_fee' => 8_000]);
    $request->payments()->update(['paid_at' => now()]);
    $request = $request->fresh();

    $preparing = __('buyer.request_detail.banner_preparing_heading');
    $shipped = __('buyer.request_detail.banner_shipped_heading', ['carrier' => __('carriers.ems'), 'tracking' => 'EJ123456789JP']);
    $delivered = __('buyer.request_detail.banner_delivered_heading');

    // ordered_to_vendor -> in_transit_to_us -> at_warehouse: all "being prepared".
    expect($request->status)->toBe(RequestStatus::OrderedToVendor)
        ->and(str_contains(bannerHtml($request), $preparing))->toBeTrue('ordered_to_vendor should read "being prepared"');

    $request = app(MarkVendorShippedAction::class)->execute($request, $vendorUser->vendorProfile, false, 'sagawa', 'VENDOR-LEG-2222');
    expect($request->status)->toBe(RequestStatus::InTransitToUs)
        ->and(str_contains(bannerHtml($request), $preparing))->toBeTrue('in_transit_to_us should read "being prepared"');

    $request = app(MarkReceivedAtWarehouseAction::class)->execute($request);
    expect($request->status)->toBe(RequestStatus::AtWarehouse)
        ->and(str_contains(bannerHtml($request), $preparing))->toBeTrue('at_warehouse should read "being prepared"');

    // shipped: "On its way" with the carrier's display name, never "being prepared".
    $request = app(ShipToBuyerAction::class)->execute($request, 'ems', 'EJ123456789JP');
    $html = bannerHtml($request);
    expect(str_contains($html, $shipped))->toBeTrue('shipped should read "On its way · EMS (Japan Post) EJ123456789JP"')
        ->and(str_contains($html, 'being prepared'))->toBeFalse('shipped must not still read "being prepared"')
        ->and(str_contains($html, 'being processed'))->toBeFalse('shipped must not still read "being processed"')
        // Isolation: the vendor's own leg never reaches the buyer.
        ->and(str_contains($html, 'VENDOR-LEG-2222'))->toBeFalse('buyer page shows the vendor-leg tracking number')
        ->and(str_contains($html, __('carriers.sagawa')))->toBeFalse('buyer page shows the vendor-leg carrier');

    // received: "Delivered", never "being prepared" or "On its way".
    $request = app(ConfirmDeliveryAction::class)->execute($request, $request->buyer->user);
    $html = bannerHtml($request);
    expect($request->status)->toBe(RequestStatus::Received)
        ->and(str_contains($html, $delivered))->toBeTrue('received should read "Delivered"')
        ->and(str_contains($html, 'being prepared'))->toBeFalse('received must not read "being prepared"')
        ->and(str_contains($html, $shipped))->toBeFalse('received must not still read "On its way"');
});

it('reads "being prepared" straight after payment', function () {
    [$request] = confirmedOrderWithTwoVendors(DeliveryMethod::Deliver);
    $request->update(['status' => RequestStatus::Paid, 'confirmed_vendor_id' => null, 'shipping_method' => ShippingMethod::Standard, 'shipping_fee' => 8_000]);

    expect(str_contains(bannerHtml($request), __('buyer.request_detail.banner_preparing_heading')))->toBeTrue();
});

it('keeps the free-order wording while a free order is being prepared', function () {
    [$request] = confirmedOrderWithTwoVendors(DeliveryMethod::Deliver);
    $request->update(['status' => RequestStatus::Paid, 'is_free' => true, 'buyer_price' => 0, 'shipping_method' => ShippingMethod::Standard, 'shipping_fee' => 0]);

    $html = bannerHtml($request);
    expect(str_contains($html, __('buyer.request_detail.banner_preparing_heading_free')))->toBeTrue()
        ->and(str_contains($html, __('buyer.request_detail.banner_preparing_heading')))->toBeFalse('free order shows the paid wording');
});

it('shows a typed "Other" carrier as typed in the shipped banner', function () {
    [$request] = confirmedOrderWithTwoVendors(DeliveryMethod::Deliver);
    $request->update([
        'status' => RequestStatus::Shipped, 'shipping_method' => ShippingMethod::Standard, 'shipping_fee' => 8_000,
        'buyer_carrier' => 'Nippon Express Air', 'buyer_tracking' => 'NX-1', 'shipped_to_buyer_at' => now(),
    ]);
    $request->payments()->update(['paid_at' => now()]);

    expect(str_contains(bannerHtml($request), 'On its way · Nippon Express Air NX-1'))->toBeTrue();
});
