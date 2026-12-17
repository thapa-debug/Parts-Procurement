<?php

return [

    'vendor_master' => [
        'title' => 'Vendors',
        'subheading' => 'Manage vendor accounts: create, suspend, resume, and reset temporary passwords.',
        'search_placeholder' => 'Search by company, contact, or email...',
        'create_button' => 'New vendor',
        'empty' => 'No vendors yet. Add one to get started.',
        'empty_search' => 'No vendors match your search.',

        'table' => [
            'company' => 'Company',
            'contact' => 'Contact',
            'email' => 'Login email',
            'delivery_method' => 'Delivery',
            'status' => 'Status',
            'actions' => 'Actions',
        ],

        'status' => [
            'active' => 'Active',
            'suspended' => 'Suspended',
        ],

        'suspend_button' => 'Suspend',
        'resume_button' => 'Resume',
        'reset_password_button' => 'Reset password',
        'suspend_confirm' => 'Suspend :company? They will no longer be sent new inquiries.',
        'reset_password_confirm' => "Reset :company's temporary password? Their current password stops working immediately.",

        'create_form' => [
            'title' => 'New vendor',
            'name_label' => 'Contact name',
            'name_placeholder' => 'e.g. Jane Smith',
            'name_help' => 'The name shown on this vendor\'s login account.',
            'email_label' => 'Login email',
            'email_placeholder' => 'you@example.com',
            'company_name_label' => 'Company name',
            'company_name_placeholder' => 'e.g. Acme Dismantlers Co.',
            'contact_person_label' => 'Contact person',
            'contact_person_placeholder' => 'e.g. Jane Smith',
            'contact_person_help' => 'Who to reach at this vendor for day-to-day communication.',
            'phone_label' => 'Phone',
            'phone_placeholder' => 'e.g. 03-1234-5678',
            'notify_email_label' => 'Notification email',
            'notify_email_placeholder' => 'you@example.com',
            'notify_email_help' => 'Where new inquiry broadcasts are sent -- can differ from the login email above.',
            'delivery_method_label' => 'Delivery method',
            'delivery_method_help' => 'How this vendor gets purchased parts to us.',
            'submit' => 'Create vendor',
            'cancel' => 'Cancel',
        ],

        'reveal' => [
            'created_heading' => 'Vendor created',
            'reset_heading' => 'Password reset',
            'warning' => 'Save this now -- it will not be shown again. Relay it to the vendor yourself; the system never emails it.',
        ],

        'back_link' => 'Back to vendors',
    ],

    'buyer_master' => [
        'title' => 'Buyers',
        'subheading' => 'Manage buyer accounts: create and reset temporary passwords.',
        'search_placeholder' => 'Search by company, member code, name, or email...',
        'create_button' => 'New buyer',
        'empty' => 'No buyers yet. Add one to get started.',
        'empty_search' => 'No buyers match your search.',

        'table' => [
            'company' => 'Company',
            'member_code' => 'Member code',
            'contact' => 'Contact',
            'email' => 'Login email',
            'actions' => 'Actions',
        ],

        // Buyer-only (CLAUDE.md §14) -- vendors have no approval concept,
        // so this stays scoped here rather than in the shared admin.verification
        // namespace the way the Verification badge is.
        'approval' => [
            'column' => 'Approval',
            'approved_badge' => 'Approved',
            'pending_badge' => 'Pending',
            'approve_button' => 'Approve',
            'pending_only_label' => 'Pending approval only',
        ],

        'reset_password_button' => 'Reset password',
        'reset_password_confirm' => "Reset :company's temporary password? Their current password stops working immediately.",

        'create_form' => [
            'title' => 'New buyer',
            'name_label' => 'Contact name',
            'name_placeholder' => 'e.g. Jane Smith',
            'email_label' => 'Login email',
            'email_placeholder' => 'you@example.com',
            'company_name_label' => 'Company name',
            'company_name_placeholder' => 'e.g. Acme Imports Ltd',
            'phone_label' => 'Phone',
            'phone_placeholder' => 'e.g. +61 4 1234 5678',
            'country_label' => 'Default destination country',
            'country_placeholder_option' => '-- Select a country --',
            'approve_immediately_label' => 'Approve immediately',
            'approve_immediately_help' => 'Checked: this buyer can act as soon as they verify their email. Unchecked: they land in the pending-approval queue instead.',
            'submit' => 'Create buyer',
            'cancel' => 'Cancel',
        ],

        'reveal' => [
            'created_heading' => 'Buyer created',
            'reset_heading' => 'Password reset',
            'warning' => 'Save this now -- it will not be shown again. Relay it to the buyer yourself; the system never emails it.',
        ],

        'back_link' => 'Back to buyers',
    ],

    // Shared across every admin-created-account reveal ceremony (vendor,
    // buyer, ...): heading/warning are context-specific and come from the
    // caller instead, since "Vendor created" would be wrong copy for a buyer.
    'reveal' => [
        'for' => 'Temporary password for :company',
        'copy_button' => 'Copy',
        'copied' => 'Copied',
        'acknowledge_label' => "I've saved this password",
        'dismiss_button' => 'Done',
        'verification_sent' => 'A verification email has been sent to :email. They\'ll need to verify before they can act.',
    ],

    // Shared by the vendor/buyer detail-edit view (<x-admin.profile-edit-form>):
    // the account block's labels are domain-agnostic (name/email mean the
    // same thing for a vendor or a buyer), unlike the editable fields below
    // it, which each caller supplies its own labels/fields for.
    // Buyer detail page: approval status + Approve (BuyerDetail::approve()).
    'buyer_detail' => [
        'approval' => [
            'pending' => 'This buyer is awaiting approval and cannot create part requests until approved.',
            'unverified_note' => 'They also still need to verify their email address before they can create requests.',
            'approved' => 'Approved :date.',
            'approved_by' => 'Approved :date by :admin.',
            'approved_toast' => 'Buyer approved. They have been notified by email.',
        ],
    ],

    'profile_edit' => [
        'edit_link' => 'Edit',
        'account_section' => 'Account',
        'name_label' => 'Name',
        'email_label' => 'Login email',
        'save_button' => 'Save changes',
        'saved' => 'Saved.',
    ],

    // Shared by the vendor/buyer master lists: the "act" gate (CLAUDE.md 14)
    // is role-agnostic, so both a vendor and a buyer can be unverified and
    // need the exact same badge/action -- neither the badge nor the resend
    // button is vendor- or buyer-specific copy.
    'verification' => [
        'column' => 'Verification',
        'verified_badge' => 'Verified',
        'unverified_badge' => 'Unverified',
        'resend_button' => 'Resend verification email',
        'resent' => 'Sent.',
    ],

    // <x-admin.row-actions-menu>'s trigger button text -- shared, since the
    // menu itself is domain-agnostic (see CONVENTIONS.md).
    'row_actions' => [
        'trigger' => 'Actions',
    ],

    'settings' => [
        'title' => 'Settings',
        'heading' => 'Settings',
        'subheading' => 'Controls the live margin PricingService applies to every quote, the shipping weight brackets used to calculate shipping fees, the address the system sends mail from, and the reference data (countries, makers) offered on buyer-facing forms.',

        'nav' => [
            'general' => 'General',
            'countries' => 'Countries',
            'makers' => 'Makers',
            'shipping_brackets' => 'Shipping',
            'company_addresses' => 'Receiving addresses',
        ],

        'margin_section' => 'Margin',
        'margin_rate_label' => 'Margin rate (%)',
        'margin_rate_placeholder' => 'e.g. 20',
        'margin_min_fee_label' => 'Minimum margin fee (¥)',
        'margin_min_fee_placeholder' => 'e.g. 2000',
        'margin_help' => 'Applied margin is whichever is larger: the percentage of cost price, or the minimum fee floor.',

        'sender_section' => 'Notifications',
        'admin_sender_email_label' => 'Admin sender email',
        'admin_sender_email_placeholder' => 'no-reply@yourcompany.com',
        'admin_sender_email_help' => 'The "from" address used when the system emails buyers and vendors.',

        'save_button' => 'Save settings',
        'saved' => 'Saved.',

        'countries_section' => 'Countries',
        'countries_help' => 'Countries buyers can select as their default destination. Deactivate instead of deleting -- existing buyer records keep their country even after it stops appearing in the dropdown.',
        'country_name_label' => 'Country name',
        'country_name_placeholder' => 'e.g. Singapore',
        'add_country_button' => 'Add country',
        'country_added' => 'Country added.',
        'country_updated' => 'Country updated.',
        'country_search_placeholder' => 'Search countries...',
        'country_empty' => 'No countries yet. Add one above.',
        'country_empty_search' => 'No countries match your search.',
        'country_table' => [
            'name' => 'Name',
            'status' => 'Status',
            'actions' => 'Actions',
        ],
        'country_status' => [
            'active' => 'Active',
            'inactive' => 'Inactive',
        ],
        'edit_country_button' => 'Edit',
        'save_country_button' => 'Save',
        'cancel_button' => 'Cancel',
        'activate_country_button' => 'Activate',
        'deactivate_country_button' => 'Deactivate',

        'makers_section' => 'Makers',
        'makers_help' => 'Makers buyers can select on a part request. Deactivate instead of deleting -- existing requests keep their maker even after it stops appearing in the dropdown.',
        'maker_name_label' => 'Maker name',
        'maker_name_placeholder' => 'e.g. Isuzu',
        'add_maker_button' => 'Add maker',
        'maker_added' => 'Maker added.',
        'maker_updated' => 'Maker updated.',
        'maker_search_placeholder' => 'Search makers...',
        'maker_empty' => 'No makers yet. Add one above.',
        'maker_empty_search' => 'No makers match your search.',
        'maker_table' => [
            'name' => 'Name',
            'status' => 'Status',
            'actions' => 'Actions',
        ],
        'maker_status' => [
            'active' => 'Active',
            'inactive' => 'Inactive',
        ],
        'edit_maker_button' => 'Edit',
        'save_maker_button' => 'Save',
        'activate_maker_button' => 'Activate',
        'deactivate_maker_button' => 'Deactivate',

        'shipping_brackets_section' => 'Shipping weight brackets',
        'shipping_brackets_help' => 'The shipping fee for a request is calculated automatically from the weight the vendor reports, using these brackets, at the moment the admin presents the quote -- not at checkout. Leave "Up to (kg)" blank for the top bracket ("and above", for very heavy items) -- only one bracket may be left blank at a time.',
        'bracket_upper_kg_label' => 'Up to (kg)',
        'bracket_upper_kg_placeholder' => 'e.g. 20, blank = and above',
        'bracket_upper_kg_help' => 'Blank means "and above" -- the catch-all bracket for anything heavier than every other bracket.',
        'bracket_fee_label' => 'Fee (¥)',
        'bracket_fee_placeholder' => 'e.g. 8000',
        'add_bracket_button' => 'Add bracket',
        'bracket_catch_all_exists' => 'Only one bracket can be left blank ("and above") at a time -- edit or delete the existing one first.',
        'bracket_table' => [
            'range' => 'Weight range',
            'fee' => 'Fee',
            'actions' => 'Actions',
        ],
        'bracket_range_from_zero' => 'Up to :to kg',
        'bracket_range' => 'Over :from kg, up to :to kg',
        'bracket_range_and_above' => 'Over :from kg (and above)',
        'bracket_empty' => 'No shipping weight brackets configured yet -- add one above.',
        'edit_bracket_button' => 'Edit',
        'save_bracket_button' => 'Save',
        'delete_bracket_button' => 'Delete',
        'delete_bracket_confirm' => 'Delete this shipping bracket? This cannot be undone.',

        'company_addresses_section' => 'Company receiving addresses',
        'company_addresses_help' => 'Our own locations that vendors deliver purchased parts to. When confirming an order to a vendor, you pick one of these. Buyers never see them.',
        'company_address_japanese_hint' => 'Enter the address in Japanese (e.g. 千葉県 / 千葉市中央区 / 港2-3-4) -- it appears as-is in the Japanese order emails sent to vendors.',
        'company_address_add_heading' => 'Add a receiving address',
        'company_address_edit_heading' => 'Edit receiving address',
        'company_address_label_label' => 'Name',
        'company_address_label_placeholder' => 'e.g. Head office, Chiba yard',
        'company_address_label_help' => 'A short name you will pick from when confirming an order.',
        'company_address_recipient_name_label' => 'Receiving contact',
        'company_address_recipient_name_placeholder' => 'e.g. Receiving desk / Taro Yamada',
        'company_address_phone_label' => 'Phone',
        'company_address_phone_placeholder' => 'e.g. 043-123-4567',
        'company_address_postal_code_label' => 'Postal code',
        'company_address_postal_code_placeholder' => 'e.g. 260-0001',
        'company_address_prefecture_label' => 'Prefecture',
        'company_address_prefecture_placeholder' => 'e.g. Chiba',
        'company_address_city_label' => 'City / ward',
        'company_address_city_placeholder' => 'e.g. Chiba-shi Chuo-ku',
        'company_address_line1_label' => 'Address line 1',
        'company_address_line1_placeholder' => 'e.g. 1-2-3 Chuo',
        'company_address_line2_label' => 'Address line 2',
        'company_address_line2_placeholder' => 'e.g. Building, gate, or yard number',
        'add_company_address_button' => 'Add address',
        'save_company_address_button' => 'Save changes',
        'company_address_saved' => 'Receiving address saved.',
        'company_address_empty' => 'No receiving addresses yet -- add one so orders can be confirmed to vendors.',
        'edit_company_address_button' => 'Edit',
        'delete_company_address_button' => 'Delete',
        'delete_company_address_confirm' => 'Delete ":label"? Orders already confirmed to this address keep their own copy of it.',
    ],

    'dashboard' => [
        'title' => 'Dashboard',
        'subheading' => 'Sales and margin from orders with a confirmed payment.',
        'period_label' => 'Reporting period',
        'periods' => [
            'today' => 'Today',
            '7d' => '7D',
            '30d' => '30D',
            'qtd' => 'QTD',
            'ytd' => 'YTD',
        ],
        'range' => ':from – :to',
        'compared_with' => 'vs :from – :to',

        'cards' => [
            'sales_revenue' => 'Sales revenue',
            'gross_margin' => 'Gross margin earned',
            'completed_orders' => 'Completed orders',
            'average_order_value' => 'Avg order value',
            'average_margin_per_order' => 'Avg margin / order',
            'shipping_fees' => 'Shipping fees collected',
        ],
        'margin_of_sales' => ':percent% of sales',
        'free_orders_note' => '{1} incl. :count free order (¥:amount absorbed)|[2,*] incl. :count free orders (¥:amount absorbed)',
        'paid_orders_only' => 'Paid orders only (free orders excluded)',
        'vs_previous' => 'vs previous',
        'no_comparison' => '— no previous figure to compare',
    ],

    'request_board' => [
        'title' => 'Requests',
        // Header subline: how many requests are in the "Needs your action" group, across every tab.
        'needs_attention' => '{0} Nothing needs your attention right now|{1} 1 request needs your attention|[2,*] :count requests need your attention',
        'search_placeholder' => 'Search code, buyer, car model, or part',
        'search_label' => 'Search requests',
        'search_shortcut' => 'Press / to search',
        'empty' => 'No requests here yet.',
        'empty_all' => 'No requests yet. Once a buyer submits one, it will appear here.',

        'tabs' => [
            'new' => 'New request',
            'inquiring' => 'Inquiring suppliers',
            'quoted' => 'Quote provided',
            'order_confirmed' => 'Order confirmed',
            'shipped' => 'Shipped',
            'completed' => 'Completed',
            'all' => 'All',
        ],

        'table' => [
            'request' => 'Request',
            'buyer' => 'Buyer',
            'vehicle' => 'Vehicle · Chassis',
            'part' => 'Part',
            'vendor_quotes' => 'Vendor quotes',
            'status' => 'Status',
            'updated' => 'Updated',
        ],

        // Row groups within the active tab (PartRequest::needsAdminAction()).
        'groups' => [
            'needs_action' => 'Needs your action',
            'waiting' => 'Waiting on others',
        ],

        // Vendor-quotes column: responded = real quotes + no-stock replies.
        'responded' => ':responded of :invited responded',
        'not_sent' => 'Not sent to vendors',

        'part_type' => [
            'used' => 'Used',
            'new' => 'New',
            'both' => 'Either',
        ],

        'free_badge' => 'Free (無償)',
        // A `new` request with a reference URL -- the admin can source it
        // directly (SetUrlPriceAction) instead of sending it to vendors.
        'reference_url_badge' => 'Reference URL',
        'reference_url_badge_title' => 'Has a reference URL -- can be sourced directly instead of sent to vendors',
        'url_sourced_badge' => 'URL-sourced',

        // Vendor-inquiry progress: real quotes out of the vendors invited.
        'quotes_received' => '{1} :quotes / :invited quote received|[0,*] :quotes / :invited quotes received',
        'no_stock_replies' => ':count no stock',
        'quotes_received_title' => ':quotes of :invited invited vendors have sent a quote; :no_stock replied no stock.',
    ],

    'request_detail' => [
        'breadcrumb_label' => 'Breadcrumb',
        'received_at' => 'Received :date',
        // Hover text on a derived status pill (Quotes to review): the real status.
        'status_title' => 'Status: :status',
        'stepper' => [
            'aria_label' => 'Request progress',
            'skipped_url_sourced' => 'Skipped -- sourced from URL',
        ],

        'buyer_label' => 'Buyer',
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

        'paid_banner_heading' => 'Payment confirmed',
        'paid_banner_body' => 'Paid :date. The vendor purchase can now be confirmed.',
        'paid_banner_body_url' => 'Paid :date. You can now buy the part from the reference URL and mark it as purchased.',

        'payment_summary_section' => 'Payment summary',
        'payment_summary_amount' => 'Amount charged',
        'payment_summary_gateway' => 'Gateway',
        'payment_summary_shipping_method' => 'Shipping method',
        'payment_summary_paid_at' => 'Paid at',
        'payment_summary_shipping_to' => 'Shipping to',

        'confirm_order_section' => 'Confirm order to vendor',
        'confirm_order_help' => 'Purchase the part from the vendor the buyer chose, and tell them which of our locations to deliver it to.',
        'confirm_order_vendor_label' => 'Vendor',
        'confirm_order_delivery_method_label' => 'How this vendor delivers',
        'confirm_order_address_label' => 'Deliver to (our receiving address)',
        'confirm_order_address_placeholder' => '-- Select a receiving address --',
        'confirm_order_address_help' => 'Shown to the vendor on their order. Fixed once confirmed -- later edits in Settings won\'t change it.',
        'confirm_order_button' => 'Confirm order to vendor',
        'confirm_order_confirm' => 'Confirm this purchase with the vendor? The delivery address cannot be changed afterwards.',
        'confirm_order_payment_pending' => 'Waiting for the buyer\'s payment to be confirmed. You can confirm the order once it is.',
        'confirm_order_payment_error' => 'This order can\'t be confirmed yet -- the buyer\'s payment is not confirmed.',
        'confirm_order_no_addresses' => 'No company receiving addresses are set up yet.',
        'confirm_order_settings_link' => 'Add one in Settings',
        'order_confirmed_toast' => 'Order confirmed to the vendor.',

        'order_confirmed_section' => 'Order confirmed to vendor',
        'order_confirmed_vendor_label' => 'Vendor',
        'order_confirmed_deliver_to_label' => 'Vendor delivers to',

        // Reference-URL (admin-sourced) flow -- an alternative to the
        // vendor broadcast, only for a `new` request with a reference URL.
        'url_source_section' => 'Or: source from the reference URL',
        'url_source_help' => 'Buy this part from the buyer\'s own reference URL instead of sending it to vendors. Enter what it costs there and its weight; the buyer is shown the marked-up price straight away. This replaces the vendor inquiry -- it can\'t be undone.',
        'url_source_open_link' => 'Open reference URL',
        'url_cost_label' => 'URL cost (¥)',
        'url_cost_help' => 'What the part costs at the URL, in yen. Admin only -- never shown to the buyer.',
        'url_weight_label' => 'Weight (kg)',
        'url_weight_help' => 'Used to calculate Regular shipping from the weight brackets in Settings.',
        'url_preview_heading' => 'Buyer will see',
        'url_preview_incomplete' => 'Enter the cost and weight to preview the price.',
        'url_preview_no_bracket' => 'No shipping bracket covers this weight -- check Settings.',
        'url_price_button' => 'Price & send to buyer',
        'url_price_confirm' => 'Price this request from its reference URL and send the quote to the buyer? It will no longer be sent to vendors, and the price can\'t be changed afterwards.',
        'url_price_error' => 'This request can\'t be priced from its URL any more -- it may already be priced or sent to vendors. Please refresh the page.',
        'url_price_no_bracket' => 'No shipping weight bracket covers this weight. Add one in Settings, or enter a shipping override.',
        'url_priced_toast' => 'Priced from the reference URL. The buyer has been notified.',

        'url_priced_section' => 'Priced from reference URL',
        'url_priced_help' => 'Sourced directly from the buyer\'s reference URL -- no vendors were involved.',
        'url_priced_badge' => 'URL-sourced',
        'url_override_reason_label' => 'Override reason (admin only)',

        'url_purchase_section' => 'Mark purchased from URL',
        'url_purchase_help' => 'Buy the part from the reference URL, then record it here. Shipping to the buyer follows as for any order.',
        'url_purchase_payment_pending' => 'Waiting for the buyer\'s payment to be confirmed. You can mark the part as purchased once it is.',
        'url_purchase_reference_label' => 'Purchase reference',
        'url_purchase_reference_placeholder' => 'e.g. the site\'s order number (optional)',
        'url_purchase_reference_help' => 'Admin only -- never shown to the buyer.',
        'url_purchase_button' => 'Mark as purchased',
        'url_purchase_confirm' => 'Mark this part as purchased from the reference URL? This can\'t be undone.',
        'url_purchase_error' => 'This request isn\'t sourced from its reference URL. Please refresh the page.',
        'url_purchased_toast' => 'Marked as purchased from the reference URL.',

        'url_purchased_section' => 'Purchased from reference URL',

        // Leg 1 receipt: the part reaching the warehouse (Phase 5 Stage 3).
        'warehouse_receive_section' => 'Mark received at warehouse',
        'warehouse_receive_help' => 'The vendor has sent this part. Once it arrives and you have checked it, mark it received -- it will then be ready to ship to the buyer.',
        'warehouse_receive_help_url' => 'You purchased this part from the reference URL. Once it arrives and you have checked it, mark it received -- it will then be ready to ship to the buyer.',
        'warehouse_receive_button' => 'Mark received at warehouse',
        'warehouse_receive_busy' => 'Saving...',
        'warehouse_receive_confirm' => 'Mark this part as received at the warehouse? This can\'t be undone.',
        'warehouse_received_toast' => 'Marked as received at the warehouse -- ready to ship to the buyer.',
        'warehouse_receive_error' => 'This request can\'t be marked received from its current status. The page has been refreshed.',
        'warehouse_received_section' => 'Received at warehouse',
        'warehouse_received_at_label' => 'Received',
        'vendor_ship_method_label' => 'Vendor sent it',
        'vendor_ship_method_ship' => 'Shipped by carrier',
        'vendor_ship_method_handover' => 'Handed over in person',
        'vendor_carrier_label' => 'Carrier',
        'vendor_tracking_label' => 'Tracking number',
        'vendor_invoice_label' => 'Vendor invoice',
        'vendor_invoice_download' => 'Download invoice',
        'vendor_invoice_none' => 'Not attached',

        // Leg 2: shipping the part on to the buyer (Phase 5 Stage 4).
        'ship_to_buyer_section' => 'Ship to buyer',
        'ship_to_buyer_help' => 'The carrier is suggested from the shipping method the buyer paid for -- change it if you are sending it another way. The buyer is emailed the carrier and tracking number.',
        'ship_to_buyer_paid_method_label' => 'Buyer paid for',
        'ship_to_buyer_free_order' => 'Free order -- no shipping charged',
        'ship_to_buyer_carrier_label' => 'Carrier',
        'ship_to_buyer_carrier_placeholder' => 'Choose a carrier',
        'ship_to_buyer_carrier_other_label' => 'Carrier name',
        'ship_to_buyer_tracking_label' => 'Tracking number',
        'ship_to_buyer_button' => 'Ship to buyer',
        'ship_to_buyer_busy' => 'Saving...',
        'ship_to_buyer_confirm' => 'Mark this order shipped and email the buyer the tracking number? This can\'t be undone.',
        'shipped_to_buyer_toast' => 'Shipped -- the buyer has been sent the tracking number.',
        'ship_to_buyer_error' => 'This request can\'t be shipped from its current status. The page has been refreshed.',
        'shipped_to_buyer_section' => 'Shipped to buyer',
        'shipped_to_buyer_at_label' => 'Shipped',
        'mark_delivered_help' => 'Waiting for the buyer to confirm receipt. If they don\'t, you can mark it delivered yourself.',
        'mark_delivered_button' => 'Mark delivered',
        'mark_delivered_busy' => 'Saving...',
        'mark_delivered_confirm' => 'Mark this order delivered on the buyer\'s behalf? This closes the order.',
        'marked_delivered_toast' => 'Marked delivered -- the order is closed.',
        'mark_delivered_error' => 'This request can\'t be marked delivered from its current status. The page has been refreshed.',
        'delivered_at_label' => 'Delivered',
        'url_purchased_reference_label' => 'Purchase reference',

        'broadcast_section' => 'Send to vendors (打診)',
        'broadcast_help' => 'Select which active vendors should receive this inquiry. Suspended vendors are never shown here and can\'t be selected.',
        'select_all_button' => 'Select all',
        'no_active_vendors' => 'There are no active vendors to send this to yet. Activate or add a vendor first.',
        'send_button' => 'Send inquiry',
        'select_at_least_one' => 'Select at least one vendor before sending.',
        'sent_confirmation' => 'Inquiry sent to :count vendor(s).',
        'broadcast_error' => 'Something went wrong sending this inquiry. Please refresh the page and try again.',

        'compare_section' => 'Vendor quotes',
        'compare_help' => 'Check the vendor replies you want to present as priced quotes, then click "Present to buyer" to confirm.',
        'compare_locked_help' => 'This request has already been paid for -- quotes can no longer be presented.',
        'compare_awaiting_payment_help' => 'The buyer has started paying for the selected quote -- quotes can no longer be presented. This moves to Paid once the payment is confirmed.',
        'no_vendor_responses' => 'No vendor responses yet -- check back once an invited vendor replies.',
        'no_stock_badge' => 'No stock',
        'present_checkbox_label' => 'Select to present',
        'select_all_quotes' => 'Select all',

        // Bottom action bar. :letters is filled in client-side (e.g. "A, B").
        'present_bar_none' => 'Tick the quotes to present to :buyer',
        'present_bar_selected_one' => 'Quote :letters selected for :buyer',
        'present_bar_selected_many' => 'Quotes :letters selected for :buyer',
        'present_bar_isolation_note' => 'The buyer sees grade, photos, condition notes, lead time and price -- never the vendor name or cost.',
        'present_count_button_one' => 'Present 1 quote to buyer',
        'present_count_button_many' => 'Present :count quotes to buyer',

        // Right sidebar.
        'request_info_section' => 'Request',
        'country_label' => 'Country',
        'ships_to_label' => 'Ships to',
        'inquiry_panel_section' => 'Vendor inquiry · 打診',
        'inquiry_sent_at' => 'Sent :date',
        'invited_at' => 'invited :date',
        'vendor_reply' => [
            'quoted' => 'Quoted',
            'no_stock' => 'No stock',
            'pending' => 'Pending',
        ],
        'pending_replies' => ':count pending',
        'replied_at' => 'replied :date',

        // Quote-comparison row labels (label + small hint underneath).
        'quote_row' => 'Quote',
        'photos_row' => 'Photos',
        'quality_rank_hint' => 'S · A · B · C',
        'admin_only_hint' => 'admin only',
        'markup_row' => 'Markup',
        'markup_hint' => 'rate · margin',
        'margin_amount' => '+¥:amount margin',
        'min_fee_applied' => 'minimum fee',
        'markup_free' => 'None (free order)',
        'part_only_hint' => 'part only',
        'shipping_hint' => 'weight bracket',
        'shipping_overridden_note' => 'overridden',
        'buyer_total_row' => 'Buyer total',
        'buyer_total_hint' => 'part + shipping',
        'dimensions_row' => 'Dimensions',
        'dimensions_hint' => 'L × W × H',
        'condition_notes_row' => 'Condition notes',
        'condition_notes_hint' => 'from vendor',
        'quote_status_row' => 'Status',
        'quote_status_hint' => 'this quote',
        'checked_to_present' => 'Selected · not yet presented',
        'not_presented' => 'Not presented',
        'presented_badge' => 'Presented',
        'buyer_selected_badge' => 'Buyer selected',
        'paid_badge' => 'Paid',
        'free_confirmed_badge' => 'Free -- confirmed',
        // On the quote the order was confirmed to (ConfirmOrderToVendorAction).
        'order_confirmed_badge' => 'Order confirmed',
        // Busy labels on the irreversible buttons (<x-ui.button busy-target>).
        'confirm_order_busy' => 'Confirming order…',
        'url_purchase_busy' => 'Saving…',
        'cost_price_column' => 'Cost price',
        'buyer_price_column' => 'Buyer price',
        'quality_rank_column' => 'Quality',
        'lead_time_column' => 'Lead time',
        'weight_column' => 'Weight',
        'shipping_fee_column' => 'Shipping',
        'shipping_override_label' => 'Override shipping fee (¥)',
        'shipping_override_reason_label' => 'Reason for override',
        'shipping_override_reason_placeholder' => 'Required if overriding -- e.g. oversized crate needed',
        'free_badge' => 'Free (無償)',
        'present_as_free_label' => 'Present as free (無償) -- buyer pays ¥0',
        'present_as_free_help' => 'The buyer sees ¥0 for both the part and shipping. The vendor cost is still recorded for your own accounting -- you\'re absorbing it. Applies to every quote checked above; a request cannot mix free and paid quotes.',
        'select_at_least_one_quote' => 'Check at least one quote to present before continuing.',
        'present_selected_button' => 'Present to buyer',
        'present_selected_confirm' => 'Present the selected quote(s) to the buyer?',
        'present_quote_error' => 'Something went wrong presenting these quotes. Please refresh the page and try again.',
        'presented_toast' => 'Presented :count quote(s) to buyer.',
    ],

];
