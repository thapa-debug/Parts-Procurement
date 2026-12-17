<?php

return [
    // <livewire:notification-center> chrome -- role-agnostic, shared by all
    // three portals (see app/Livewire/NotificationCenter.php).
    'center' => [
        'bell_label' => 'Notifications',
        'heading' => 'Notifications',
        'mark_all_read_button' => 'Mark all as read',
        'empty' => 'No notifications yet.',
    ],

    // One line per Notification class's 'type' key (see app/Notifications/*)
    // -- the notification centre reads the stored `data` array and renders
    // the matching line here, rather than freezing translated text into the
    // database at fire time. Params match each notification's own
    // toArray() keys exactly (NotificationCenter::notificationText()
    // pre-formats buyer_price with thousands separators before this runs).
    'types' => [
        'request_broadcast' => 'New inquiry: :part_name (:request_code).',
        'order_confirmed_to_vendor' => 'Order confirmed: :part_name (:request_code) -- please deliver to :receiving_label.',
        'vendor_response_submitted' => ':vendor_company_name responded to :request_code.',
        'quote_presented' => 'A new quote is available for :request_code -- ¥:buyer_price.',
        // Buyer-facing only: the single-price quote (UrlQuotePricedNotification).
        // Never mentions how the part was sourced, the cost, or the margin.
        'quote_ready' => 'Your part :part_name (:request_code) is ready to purchase -- ¥:buyer_price. Pay to place your order.',
        'quote_selected' => ':buyer_company_name selected a quote for :request_code.',
        'buyer_registered' => ':buyer_company_name registered and is awaiting approval.',
        'buyer_approved' => 'Your account has been approved -- you can now submit requests.',
        'part_request_submitted' => ':buyer_company_name submitted a new request: :part_name.',
        'payment_confirmed' => 'Your payment for :request_code is confirmed -- your order is being processed.',
        'payment_confirmed_free' => 'Your free (無償) order for :request_code is confirmed -- your order is being processed.',
        'payment_confirmed_admin' => ':buyer_company_name paid for request :request_code -- ready to confirm the order to the vendor.',
        'payment_confirmed_admin_free' => ':buyer_company_name\'s free (無償) order for :request_code is confirmed -- ready to confirm the order to the vendor.',
        // Admin-only: a URL-sourced order has no vendor to confirm to.
        'payment_confirmed_admin_url' => ':buyer_company_name paid for request :request_code -- ready to purchase the part from the reference URL.',
        // Admin-only: Leg 1 done -- the vendor sent the part to Heiwa.
        'vendor_shipped' => 'Part shipped to you — :request_code (:carrier · :tracking).',
        'vendor_handed_over' => ':vendor_company_name handed over the part for :request_code in person.',
        // Buyer-facing: Leg 2 -- Heiwa's shipment to them only.
        'order_shipped' => 'Your order :request_code has shipped -- :carrier · :tracking.',
        // Admin-only: the order is delivered and closed.
        'order_delivered' => 'Delivered — :request_code closed.',
    ],

    // Count-aware bell lines, used instead of the matching `types` line when
    // the stored record carries an option_count (NotificationCenter::
    // notificationText()). quote_presented: one record per presentation
    // batch, buyer_price is the lowest price in the batch.
    'types_counted' => [
        'quote_presented' => '{1} A new quote is available for :request_code -- ¥:buyer_price.|[2,*] :count new quote options are available for :request_code, from ¥:buyer_price.',
    ],

    // Column headings + cells of the details table in the buyer quote emails
    // (resources/views/mail/buyer/quote-ready.blade.php). Buyer-safe only:
    // the option number, the grade and the marked-up price -- never cost,
    // margin or vendor.
    'quote_table' => [
        'option' => 'Option',
        'option_number' => 'Option :number',
        'grade' => 'Grade',
        'part' => 'Part',
        'price' => 'Price',
        'free' => 'Free',
        'no_grade' => '—',
    ],

    // Summary table of the buyer payment-confirmed email
    // (resources/views/mail/buyer/payment-confirmed.blade.php). Buyer figures
    // only -- the snapshotted buyer_price, shipping_fee and the amount paid.
    'payment_table' => [
        'item' => 'Item',
        'amount' => 'Amount',
        'part_price' => 'Part price',
        'shipping' => 'Shipping',
        'shipping_with_method' => 'Shipping (:method)',
        'total' => 'Total paid',
    ],

    // Details table of the buyer order-shipped email
    // (resources/views/mail/buyer/order-shipped.blade.php). Buyer-safe only:
    // the part, their own shipping method and Heiwa's shipment to them.
    'shipment_table' => [
        'item' => 'Item',
        'detail' => 'Detail',
        'part' => 'Part',
        'method' => 'Shipping method',
        'carrier' => 'Carrier',
        'tracking' => 'Tracking number',
    ],

    // Last line of the admin vendor-shipped email: whether the vendor
    // attached an invoice (it's optional -- they may invoice offline).
    'vendor_invoice' => [
        'uploaded' => 'The vendor attached their invoice -- you can open it from the request page.',
        'none' => 'No invoice was attached.',
    ],

    // Phase 3 Slice 2: email copy for each Notification class's toMail().
    // One subject/line/action per event, in the same shape/order every
    // time -- deliberately no reply-to-email framing (no_reply_notice
    // below is appended to every mail body instead), since every action
    // this app supports happens inside the portal, not over email.
    // Each event's 'title' is the heading at the top of the email body
    // (MailMessage::greeting()), replacing Laravel's generic "Hello!".
    'mail' => [
        'no_reply_notice' => 'This is an automated notification -- please log in to the portal to respond. Replies to this email are not monitored.',

        'request_broadcast' => [
            'title' => 'New inquiry — :request_code',
            'subject' => 'New inquiry: :part_name',
            'line' => 'A new part request needs your quote: :part_name (:request_code).',
            'action' => 'View request',
        ],

        'order_confirmed_to_vendor' => [
            'title' => 'Order confirmed — :request_code',
            'subject' => 'Order confirmed: :part_name (:request_code)',
            'line' => 'Your quote for :part_name (request :request_code) has been selected, and we are placing the order with you.',
            // Keyed by App\Enums\DeliveryMethod -- the vendor's own fixed
            // delivery method (vendor_profiles.delivery_method).
            'instruction' => [
                'carry' => 'Please bring the part to the delivery address below.',
                'deliver' => 'Please ship the part to the delivery address below.',
                'both' => 'Please bring or ship the part to the delivery address below.',
            ],
            'address_heading' => 'Delivery address: :label',
            'address' => ':postal_code :prefecture :city :address_line1',
            'contact' => 'Contact: :recipient_name / Tel: :phone',
            'phone_only' => 'Tel: :phone',
            'action' => 'View order',
            // Replaces the shared no_reply_notice -- there's nothing for the
            // vendor to respond to on an order confirmation.
            'closing' => 'This is an automated notification and replies are not monitored. If you have any questions, please contact us via the portal.',
        ],

        'order_delivered' => [
            'title' => 'Delivered — :request_code closed',
            'subject' => 'Delivered — :request_code closed',
            'line_buyer' => ':buyer_company_name confirmed receipt of :part_name (:request_code). The order is closed.',
            'line_admin' => ':part_name (:request_code) was marked delivered by an admin on behalf of :buyer_company_name. The order is closed.',
            'action' => 'View request',
        ],
        'order_shipped' => [
            'title' => 'Your order has shipped — :request_code',
            'subject' => 'Your order :request_code has shipped',
            'intro' => 'Good news -- :part_name (:request_code) is on its way to you.',
            'status' => 'Shipped',
            'tracking_note' => 'Use the tracking number on the carrier\'s website to follow your delivery.',
            'action' => 'View order',
        ],
        'vendor_shipped' => [
            'title' => 'Part shipped to you — :request_code',
            'subject' => 'Part shipped to you — :request_code (:carrier · :tracking)',
            'line' => ':vendor_company_name shipped :part_name (:request_code) to us.',
            'tracking' => 'Carrier: :carrier · Tracking number: :tracking',
            'action' => 'View request',
        ],
        'vendor_handed_over' => [
            'title' => 'Part handed over — :request_code',
            'subject' => 'Part handed over in person — :request_code',
            'line' => ':vendor_company_name handed over :part_name (:request_code) in person.',
            'action' => 'View request',
        ],
        'vendor_response_submitted' => [
            'title' => 'New vendor response — :request_code',
            'subject' => ':vendor_company_name responded to :request_code',
            'line' => ':vendor_company_name submitted a quote for request :request_code.',
            'action' => 'View request',
        ],

        'quote_presented' => [
            'title' => 'Quote ready — :request_code',
            'subject' => 'A new quote is ready for :request_code',
            'intro' => 'Your request :request_code has been quoted. Compare the options below, then choose one to continue to checkout.',
            'status' => '{1} Your quote is ready to review|[2,*] Your :count quote options are ready to review',
            'action' => 'Review and pay',
        ],

        // Buyer-facing only: the single-price quote (UrlQuotePricedNotification)
        // -- warmer than quote_presented, explaining the pay-then-ship flow.
        // Never mentions how the part was sourced, the cost, or the margin.
        'quote_ready' => [
            'title' => 'Quote ready — :request_code',
            'subject' => 'Your part is ready to purchase (:request_code)',
            'intro' => 'Good news -- the part you requested, :part_name (request :request_code), has been priced and is ready for you to purchase.',
            'status' => 'Your part is priced and ready to purchase',
            'shipping_note' => 'Shipping is calculated separately and shown at checkout, before you pay.',
            'next_steps' => 'To go ahead, open your request, choose your shipping method and complete payment.',
            'after_payment' => 'As soon as your payment is confirmed, we will place the order for your part and ship it to you. We will let you know when it is on its way.',
            'action' => 'Review and pay',
        ],

        'quote_selected' => [
            'title' => 'Quote selected — :request_code',
            'subject' => ':buyer_company_name selected a quote',
            'line' => ':buyer_company_name selected a quote for request :request_code -- ¥:buyer_price.',
            'action' => 'View request',
        ],

        'buyer_registered' => [
            'title' => 'New buyer registration',
            'subject' => 'New buyer registration: :buyer_company_name',
            'line' => ':buyer_company_name registered and is awaiting approval.',
            'action' => 'Review buyer',
        ],

        'buyer_approved' => [
            'title' => 'Account approved',
            'subject' => 'Your account has been approved',
            'line' => 'Your account has been approved -- you can now submit part requests.',
            'action' => 'Go to my requests',
        ],

        'part_request_submitted' => [
            'title' => 'New request received — :request_code',
            'subject' => 'New request: :part_name',
            'line' => ':buyer_company_name submitted a new request: :part_name (:request_code).',
            'action' => 'View request',
        ],

        'payment_confirmed' => [
            'title' => 'Payment confirmed — :request_code',
            'subject' => 'Your payment for :request_code is confirmed',
            'intro' => 'Thank you -- we have received your payment for :request_code. We will now place the order for your part and keep you updated.',
            'status' => 'Payment confirmed',
            'action' => 'View your order',
            'receipt_link' => 'Download your receipt (PDF)',
        ],

        'payment_confirmed_free' => [
            'title' => 'Order confirmed — :request_code',
            'subject' => 'Your free (無償) order for :request_code is confirmed',
            'intro' => 'Thank you -- your order :request_code is going ahead.',
            'status' => 'Free order confirmed',
            'line' => 'Your free (無償) order for :request_code is confirmed -- no payment was required. Your order is being processed.',
            'action' => 'View your order',
        ],

        'payment_confirmed_admin' => [
            'title' => 'Payment received — :request_code',
            'subject' => ':buyer_company_name paid for :request_code',
            'line' => ':buyer_company_name paid ¥:amount for request :request_code -- the order is now ready to confirm to the vendor.',
            'action' => 'View request',
        ],

        // Admin-only: a URL-sourced order has no vendor -- the admin buys
        // the part from the request's reference URL instead.
        'payment_confirmed_admin_url' => [
            'title' => 'Payment received — :request_code',
            'subject' => ':buyer_company_name paid for :request_code',
            'line' => ':buyer_company_name paid ¥:amount for request :request_code -- the part is now ready to purchase from the reference URL.',
            'action' => 'View request',
        ],

        'payment_confirmed_admin_free' => [
            'title' => 'Free order confirmed — :request_code',
            'subject' => ':buyer_company_name\'s free order is confirmed',
            'line' => ':buyer_company_name\'s free (無償) order for request :request_code is confirmed -- ready to confirm to the vendor.',
            'action' => 'View request',
        ],
    ],
];
