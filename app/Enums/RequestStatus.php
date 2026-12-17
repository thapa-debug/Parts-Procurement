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
    case ProcurementFailed = 'procurement_failed';
    case Shipped = 'shipped';
    case Received = 'received';
}
