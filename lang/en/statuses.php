<?php

// Status labels per audience (config/statuses.php, <x-ui.status-pill>),
// from heiwa-design-system.md §2. Each party sees only its own column --
// the visual half of the three-party isolation.

return [

    // The request stepper (x-admin.request-stepper) shows the short form of
    // these: the label up to " · " ("Paid · confirm order" -> "Paid").
    'admin' => [
        'new' => 'New',
        'vendor_inquiry' => 'Vendor inquiry',
        'quotes_to_review' => 'Quotes to review',
        'quoted' => 'Quoted to buyer',
        'awaiting_payment' => 'Awaiting payment',
        'paid' => 'Paid · confirm order',
        'ordered_to_vendor' => 'Order confirmed',
        'in_transit_to_us' => 'In transit to us',
        'at_warehouse' => 'At warehouse · ready to ship',
        'shipped' => 'Shipped to buyer',
        'received' => 'Delivered',
        'procurement_failed' => 'Procurement failed',
    ],

    // URL-sourced requests have no vendor (config/statuses.php admin_url_label).
    'admin_url' => [
        'ordered_to_vendor' => 'Purchased from URL',
    ],

    'buyer' => [
        'new' => 'Received',
        'vendor_inquiry' => 'Sourcing',
        'quotes_to_review' => 'Sourcing',
        'quoted' => 'Options ready',
        'awaiting_payment' => 'Awaiting payment',
        'paid' => 'Paid',
        // The vendor leg (in_transit_to_us, at_warehouse) is still just
        // "Preparing" to the buyer.
        'ordered_to_vendor' => 'Preparing',
        'in_transit_to_us' => 'Preparing',
        'at_warehouse' => 'Preparing',
        'shipped' => 'Shipped',
        'received' => 'Delivered',
        'procurement_failed' => 'Unavailable',
    ],

    // DRAFT English for the vendor column -- the design system specifies
    // only the Japanese (lang/ja/statuses.php). The vendor portal renders
    // in the app locale (English) until a Japanese vendor portal is on.
    'vendor' => [
        'vendor_inquiry' => 'Not answered',
        'quotes_to_review' => 'Answered',
        'quoted' => 'Answered',
        'awaiting_payment' => 'Answered',
        'ordered_to_vendor' => 'Order confirmed',
        // Leg 1 only: the vendor sees nothing once we ship to the buyer.
        'in_transit_to_us' => 'Shipped',
        'at_warehouse' => 'Received by Heiwa',
    ],

];
