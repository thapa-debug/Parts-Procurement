<?php

return [

    'inbox' => [
        'title' => 'Inbox',
        'heading' => 'Inbox',
        'subline' => 'You have :items.',
        'subline_joiner' => ':first and :second',
        'subline_confirmed' => '{1} 1 confirmed order|[2,*] :count confirmed orders',
        'subline_pending' => '{1} 1 inquiry waiting for a quote|[2,*] :count inquiries waiting for a quote',
        'subline_none' => 'Nothing is waiting on you right now.',

        'inquiries_heading' => 'Inquiries (quote requests)',

        'pending_section' => 'Awaiting reply',
        'pending_empty' => 'Nothing waiting on you right now.',

        'responded_section' => 'Replied',
        'responded_empty' => "You haven't responded to anything yet.",

        'confirmed_section' => 'Ready to ship',
        'confirmed_help' => 'Your quote was selected for these. Please deliver the part and send us your invoice.',
        'confirmed_badge' => 'Order confirmed',
        'confirmed_hint' => 'Deliver the part, then send your invoice.',
        'shipped_section' => 'Shipped · awaiting receipt',
        'shipped_help' => 'You\'ve sent these to us -- nothing more to do. Each one shows "Received by Heiwa" once it arrives.',

        'column_inquiry' => 'Inquiry',
        'column_received' => 'Received',
        'column_vehicle' => 'Vehicle',
        'column_part' => 'Part',
        'oem_label' => 'OEM :number',

        'create_quote_link' => 'Create quote',
        'view_reply_link' => 'View reply',
        'view_order_link' => 'View order',
        'paid_amount' => "You'll be paid ¥:amount (excl. tax)",

        'isolation_note' => 'End-customer details are never shown. Please direct questions to your Heiwa Parts contact.',

        'no_stock_badge' => 'No stock',
        'view_link' => 'View',

        'part_type' => [
            'used' => 'Used',
            'new' => 'New',
            'both' => 'Either',
        ],
    ],

    'request_response' => [
        'back_link' => 'Back to inbox',
        'heading_create' => 'Create quote',
        'heading_replied' => 'Your quote',
        'note_box_label' => 'Request note',

        'details_section' => 'Request details',
        'part_type_label' => 'Part type',
        'maker_label' => 'Maker',
        'car_model_label' => 'Car model',
        'vin_label' => 'VIN / chassis number',
        'oem_part_number_label' => 'OEM part number',
        'part_name_label' => 'Part name & details',
        'reference_url_label' => 'Reference URL',
        'memo_label' => 'Notes',
        'requested_at_label' => 'Requested',
        'not_provided' => '—',

        'blocked' => [
            'unverified_heading' => 'Verify your email to continue',
            'unverified_body' => "You'll be able to respond to this inquiry as soon as your email is verified. Use the banner above to resend the verification link if you need a new one.",
        ],

        'response_section' => 'Have this part? Submit your quote',
        'response_help' => 'Fill in the details below, including your wholesale price.',
        'cost_price_label' => 'Your price (excl. tax)',
        'cost_price_placeholder' => '45000',
        'cost_price_help' => 'The amount we pay you for the part.',
        'quality_rank_label' => 'Quality rank',
        'lead_time_label' => 'Lead time to ship',

        'weight_dimensions_section' => 'Packed weight & size',
        'weight_dimensions_help' => 'Measure the part as packed -- used to work out shipping.',
        'weight_label' => 'Packed weight',
        'weight_placeholder' => 'e.g. 3.5',
        'weight_unit' => 'kg',
        'dimensions_label' => 'Packed size (L × W × H)',
        'dimensions_unit' => 'cm',
        // Short placeholders for the L × W × H inputs; the *_caption full
        // names are their aria-labels.
        'length_placeholder' => 'L',
        'width_placeholder' => 'W',
        'height_placeholder' => 'H',
        'length_caption' => 'Length',
        'width_caption' => 'Width',
        'height_caption' => 'Height',

        'photos_label' => 'Part photos',
        'photos_counter' => ':count / :max',
        'photos_dropzone_label' => 'Drag & drop or click to choose',
        'photos_dropzone_help' => 'JPG, PNG or WebP · up to 10 MB each',
        'photos_help' => '1–:max photos of the actual part: overall, label, any damage.',
        'uploading' => 'Uploading',
        'max_photos_error' => 'You can attach up to :max photos.',
        'remove_photo' => 'Remove photo',
        'comment_label' => 'Condition & notes',
        'comment_placeholder' => 'e.g. no visible damage, mounting bracket intact.',
        'submit_button' => 'Send quote',

        'no_stock_section' => "Don't have it in stock?",
        'no_stock_help' => 'Reply with one tap -- no need to fill in the quote form below.',
        'no_stock_button' => 'No stock',
        'no_stock_confirm' => 'Report that you have no stock for this part?',

        'submit_error' => 'Something went wrong sending this response. Please refresh the page and try again.',

        'submitted_section' => 'Your response',
        'submitted_no_stock' => 'You reported no stock for this part.',
        'submitted_quote' => 'You quoted ¥:price, rank :rank, :lead_time.',
        'submitted_help' => 'Thanks -- your reply has been sent. We will contact you if your quote is selected.',
        'submitted_price' => 'Your price',
        'submitted_rank' => 'Grade',
        'submitted_lead_time' => 'Lead time',

        'confirmed_badge' => 'Order confirmed',
        'confirmed_heading' => 'Your quote was selected -- this order is confirmed',
        'confirmed_help' => 'Please arrange delivery of the part as below.',
        'delivery_section' => 'Deliver to',
        'copy_address' => 'Copy address',
        'copied' => 'Copied',
        'next_steps_heading' => 'Next steps',
        // Keyed by App\Enums\DeliveryMethod -- the vendor's own fixed method.
        'next_step_deliver' => [
            'carry' => 'Bring the part to the delivery address.',
            'deliver' => 'Ship the part to the delivery address.',
            'both' => 'Bring or ship the part to the delivery address.',
        ],
        'next_step_invoice' => 'Send us your invoice for this order (your quoted price: ¥:price).',
        'next_step_reference' => 'Quote request code :request_code on the delivery note and the invoice.',

        // Leg 1 of fulfilment: the "mark as shipped / handed over" form
        // (design 10b) and the read-only record after it (design 10c).
        'ship' => [
            'form_heading' => 'Mark as shipped / handed over',
            'form_help' => 'Let us know once the part is on its way, so we can expect it.',
            'mode_label' => 'How is the part getting to us?',
            'mode_ship' => 'Shipped by carrier',
            'mode_ship_help' => 'Sent with a delivery company -- enter the carrier and the tracking number.',
            'mode_handover' => 'Handed over in person',
            'mode_handover_help' => 'You bring the part to the delivery address yourself -- no carrier or tracking number needed.',
            'carrier_label' => 'Carrier',
            'carrier_placeholder' => 'Choose a carrier',
            'carrier_other_label' => 'Carrier name',
            'tracking_label' => 'Tracking number',
            'invoice_label' => 'Invoice (optional)',
            'invoice_help' => 'PDF, JPG or PNG, up to 10 MB. You can also send it to us separately.',
            'invoice_uploading' => 'Uploading...',
            'submit_ship' => 'Mark as shipped',
            'submit_handover' => 'Mark as handed over',
            'confirm' => 'Record this now? It can\'t be changed afterwards.',
            'submit_error' => 'This order can no longer be marked as shipped. Please reload the page.',
            'shipped_toast' => 'Shipment recorded -- thank you.',
            'handed_over_toast' => 'Hand-over recorded -- thank you.',

            'shipped_badge' => 'Shipped',
            'shipped_heading' => 'Shipped to Heiwa',
            'handed_over_heading' => 'Handed over to Heiwa',
            'shipped_help' => 'We\'ll update this page once the part arrives.',
            'received_badge' => 'Received by Heiwa',
            'received_heading' => 'Received by Heiwa -- thank you',
            'received_help' => 'The part has arrived. Nothing more is needed from you on this order.',
            'summary_heading' => 'Shipment details',
            'method_label' => 'Method',
            'shipped_at_label' => 'Recorded',
            'invoice_summary_label' => 'Invoice',
            'invoice_link' => 'Download invoice',
            'invoice_none' => 'Not attached',
            'received_at_label' => 'Received',
        ],
    ],

];
