<?php

use App\Enums\RequestStatus;

/*
|--------------------------------------------------------------------------
| Request status presentation -- the single source of truth
|--------------------------------------------------------------------------
|
| How each part_requests.status value LOOKS to each of the three parties
| (heiwa-design-system.md §2). Keyed by the real DB strings, via the
| RequestStatus enum so a key can never drift from the column. Read by
| <x-ui.status-pill>; StatusConfigTest fails if a status is missing here.
|
| *_label values are lang keys (lang/{en,ja}/statuses.php), never literal
| text. A null label means that audience is never shown the status, and
| the pill renders nothing for it.
|
| Colour meaning is fixed: warm = admin must act, slate = waiting on
| vendor, violet = waiting on buyer, teal = with carrier, green = done,
| red = failed.
|
| admin_url_label: the admin label for a URL-sourced request (no vendor),
| shown by <x-ui.status-pill url-sourced> and the request stepper.
|
| audience_colors: optional per-audience bg/fg/dot overriding the colours
| above for that audience only. The colour meanings above are the admin's
| (warm = "admin must act" means nothing to a buyer), so a status whose
| default colour would read wrongly to another party overrides it here.
|
| Fulfilment (docs/prototype/fulfillment_shipment_spec.md §2): each party
| sees only its own leg. The buyer sees Preparing -> Shipped -> Delivered;
| the vendor sees 注文確定 -> 発送済み -> 入荷済み and nothing after that
| (Leg 2, Heiwa -> buyer, is not theirs).
|
| 'derived' => true marks a DISPLAY-ONLY entry: never a DB value, never a
| RequestStatus case, never stored -- only ever chosen by a display rule.
|
*/

return [

    RequestStatus::New->value => [
        'admin_label' => 'statuses.admin.new',
        'buyer_label' => 'statuses.buyer.new',
        'vendor_label' => null,
        'bg' => '#fff3d6', 'fg' => '#8a4b00', 'dot' => '#e08a00',   // warm
        // To the buyer, "Received" just means we have it -- neutral
        // slate, not the admin's "act now" warm.
        'audience_colors' => [
            'buyer' => ['bg' => '#eef0f3', 'fg' => '#374151', 'dot' => '#8b95a3'],   // slate
        ],
    ],

    RequestStatus::VendorInquiry->value => [
        'admin_label' => 'statuses.admin.vendor_inquiry',
        'buyer_label' => 'statuses.buyer.vendor_inquiry',
        'vendor_label' => 'statuses.vendor.vendor_inquiry',
        'bg' => '#eef0f3', 'fg' => '#374151', 'dot' => '#8b95a3',   // slate
    ],

    // DERIVED, display-only -- NOT a DB status or RequestStatus case. A
    // vendor_inquiry request with at least one real quote in, shown warm
    // because the admin must review and present
    // (PartRequest::adminBoardStatusKey()).
    'quotes_to_review' => [
        'derived' => true,
        'admin_label' => 'statuses.admin.quotes_to_review',
        'buyer_label' => 'statuses.buyer.quotes_to_review',
        'vendor_label' => 'statuses.vendor.quotes_to_review',
        'bg' => '#ffe8d9', 'fg' => '#9a3412', 'dot' => '#ea580c',   // warm
    ],

    RequestStatus::Quoted->value => [
        'admin_label' => 'statuses.admin.quoted',
        'buyer_label' => 'statuses.buyer.quoted',
        'vendor_label' => 'statuses.vendor.quoted',
        'bg' => '#efebfc', 'fg' => '#5332a8', 'dot' => '#7c5ce0',   // violet
    ],

    RequestStatus::AwaitingPayment->value => [
        'admin_label' => 'statuses.admin.awaiting_payment',
        'buyer_label' => 'statuses.buyer.awaiting_payment',
        'vendor_label' => 'statuses.vendor.awaiting_payment',
        'bg' => '#e2d9f7', 'fg' => '#3f2391', 'dot' => '#4c2fb0',   // violet deep
    ],

    RequestStatus::Paid->value => [
        'admin_label' => 'statuses.admin.paid',
        'buyer_label' => 'statuses.buyer.paid',
        'vendor_label' => null,
        'bg' => '#ffe8d9', 'fg' => '#9a3412', 'dot' => '#ea580c',   // warm
        // To the buyer, paid is done -- green, matching the "Payment
        // confirmed" banner, not the admin's "act now" warm.
        'audience_colors' => [
            'buyer' => ['bg' => '#e2f4e8', 'fg' => '#17603a', 'dot' => '#22a35a'],   // green
        ],
    ],

    RequestStatus::OrderedToVendor->value => [
        'admin_label' => 'statuses.admin.ordered_to_vendor',
        'admin_url_label' => 'statuses.admin_url.ordered_to_vendor',
        'buyer_label' => 'statuses.buyer.ordered_to_vendor',
        'vendor_label' => 'statuses.vendor.ordered_to_vendor',
        'bg' => '#dfe3e9', 'fg' => '#1f2937', 'dot' => '#4b5563',   // slate deep
    ],

    // Leg 1 done by the vendor: the part is on its way to us.
    RequestStatus::InTransitToUs->value => [
        'admin_label' => 'statuses.admin.in_transit_to_us',
        'buyer_label' => 'statuses.buyer.in_transit_to_us',
        'vendor_label' => 'statuses.vendor.in_transit_to_us',
        'bg' => '#eef0f3', 'fg' => '#374151', 'dot' => '#8b95a3',   // slate -- waiting on the carrier
        'audience_colors' => [
            // Still just "Preparing" to the buyer -- same look as ordered_to_vendor.
            'buyer' => ['bg' => '#dfe3e9', 'fg' => '#1f2937', 'dot' => '#4b5563'],   // slate deep
            // To the vendor it's their shipment, with the carrier.
            'vendor' => ['bg' => '#e2f2f5', 'fg' => '#0e5566', 'dot' => '#1b8aa3'],  // teal
        ],
    ],

    // Received + inspected by us; the admin must now ship to the buyer.
    RequestStatus::AtWarehouse->value => [
        'admin_label' => 'statuses.admin.at_warehouse',
        'buyer_label' => 'statuses.buyer.at_warehouse',
        'vendor_label' => 'statuses.vendor.at_warehouse',
        'bg' => '#ffe8d9', 'fg' => '#9a3412', 'dot' => '#ea580c',   // warm -- admin must act
        'audience_colors' => [
            'buyer' => ['bg' => '#dfe3e9', 'fg' => '#1f2937', 'dot' => '#4b5563'],   // slate deep -- "Preparing"
            // The vendor's job is complete.
            'vendor' => ['bg' => '#e2f4e8', 'fg' => '#17603a', 'dot' => '#22a35a'],  // green
        ],
    ],

    // Leg 2 -- never shown to the vendor.
    RequestStatus::Shipped->value => [
        'admin_label' => 'statuses.admin.shipped',
        'buyer_label' => 'statuses.buyer.shipped',
        'vendor_label' => null,
        'bg' => '#e2f2f5', 'fg' => '#0e5566', 'dot' => '#1b8aa3',   // teal
    ],

    RequestStatus::Received->value => [
        'admin_label' => 'statuses.admin.received',
        'buyer_label' => 'statuses.buyer.received',
        'vendor_label' => null,
        'bg' => '#e2f4e8', 'fg' => '#17603a', 'dot' => '#22a35a',   // green
    ],

    RequestStatus::ProcurementFailed->value => [
        'admin_label' => 'statuses.admin.procurement_failed',
        'buyer_label' => 'statuses.buyer.procurement_failed',
        'vendor_label' => null,
        'bg' => '#fdeceb', 'fg' => '#9b1c1c', 'dot' => '#dc2626',   // red
    ],

];
