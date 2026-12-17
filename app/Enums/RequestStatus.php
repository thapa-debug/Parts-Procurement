<?php

namespace App\Enums;

/**
 * The part_request lifecycle (CLAUDE.md §5). Transitions are guarded --
 * never set status by hand where a guarded Action should own the
 * transition.
 */
enum RequestStatus: string
{
    case New = 'new';
    case VendorInquiry = 'vendor_inquiry';
    case Quoted = 'quoted';
    // The buyer proceeded to checkout and a payment was started, but it is
    // not confirmed yet (Stripe: PaymentIntent created, webhook pending --
    // or the buyer abandoned the card form). Only a genuinely confirmed
    // payment moves the request on to Paid.
    case AwaitingPayment = 'awaiting_payment';
    case Paid = 'paid';
    case OrderedToVendor = 'ordered_to_vendor';
    // Phase 5 fulfilment (docs/prototype/fulfillment_shipment_spec.md): Leg 1
    // -- the confirmed vendor has shipped or handed the part over to us.
    case InTransitToUs = 'in_transit_to_us';
    // Received and inspected at our warehouse; ready for Leg 2 (we ship to
    // the buyer). A URL-sourced order reaches this straight from
    // ordered_to_vendor -- it has no vendor leg.
    case AtWarehouse = 'at_warehouse';
    // Leg 2 -- we shipped the part to the buyer.
    case Shipped = 'shipped';
    // The buyer confirmed receipt (or the admin did, as an override).
    case Received = 'received';
    case ProcurementFailed = 'procurement_failed';
}
