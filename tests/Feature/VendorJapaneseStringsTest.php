<?php

// The vendor portal renders in the app locale (English) today, but every
// confirmed-order string a vendor sees has a Japanese draft ready in
// lang/ja/vendor.php -- a missing key would silently fall back to English
// (fallback_locale), so check each one really is translated.

it('has a Japanese draft for every confirmed-order string a vendor sees', function (string $key) {
    expect(__($key, [], 'ja'))->not->toBe(__($key, [], 'en'));
})->with([
    'vendor.inbox.confirmed_section',
    'vendor.inbox.confirmed_help',
    'vendor.inbox.confirmed_badge',
    'vendor.inbox.confirmed_hint',
    'vendor.request_response.confirmed_badge',
    'vendor.request_response.confirmed_heading',
    'vendor.request_response.confirmed_help',
    'vendor.request_response.delivery_section',
    'vendor.request_response.next_steps_heading',
    'vendor.request_response.next_step_deliver.carry',
    'vendor.request_response.next_step_deliver.deliver',
    'vendor.request_response.next_step_deliver.both',
    'vendor.request_response.next_step_invoice',
    'vendor.request_response.next_step_reference',
    'vendor.request_response.ship.form_heading',
    'vendor.request_response.ship.form_help',
    'vendor.request_response.ship.mode_label',
    'vendor.request_response.ship.mode_ship',
    'vendor.request_response.ship.mode_ship_help',
    'vendor.request_response.ship.mode_handover',
    'vendor.request_response.ship.mode_handover_help',
    'vendor.request_response.ship.carrier_label',
    'vendor.request_response.ship.carrier_placeholder',
    'vendor.request_response.ship.carrier_other_label',
    'vendor.request_response.ship.tracking_label',
    'vendor.request_response.ship.invoice_label',
    'vendor.request_response.ship.invoice_help',
    'vendor.request_response.ship.submit_ship',
    'vendor.request_response.ship.submit_handover',
    'vendor.request_response.ship.confirm',
    'vendor.request_response.ship.submit_error',
    'vendor.request_response.ship.shipped_toast',
    'vendor.request_response.ship.handed_over_toast',
    'vendor.request_response.ship.shipped_badge',
    'vendor.request_response.ship.shipped_heading',
    'vendor.request_response.ship.handed_over_heading',
    'vendor.request_response.ship.shipped_help',
    'vendor.request_response.ship.received_badge',
    'vendor.request_response.ship.received_heading',
    'vendor.request_response.ship.received_help',
    'vendor.request_response.ship.summary_heading',
    'vendor.request_response.ship.method_label',
    'vendor.request_response.ship.shipped_at_label',
    'vendor.request_response.ship.invoice_summary_label',
    'vendor.request_response.ship.invoice_link',
    'vendor.request_response.ship.invoice_none',
    'vendor.request_response.ship.received_at_label',
]);
