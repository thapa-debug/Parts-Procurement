<?php

namespace App\Exceptions;

use App\Models\PartRequest;
use RuntimeException;

/**
 * Guards ShipToBuyerAction -- Leg 2 of fulfilment, Heiwa shipping the part
 * on to the buyer (fulfillment_shipment_spec.md §5). A refusal writes
 * nothing and notifies no one.
 */
class ShipToBuyerNotAllowedException extends RuntimeException
{
    /** Covers a second submit too: once shipped, the status has moved on. */
    public static function wrongStatus(PartRequest $partRequest): self
    {
        return new self(
            "Request {$partRequest->request_code} cannot be shipped to the buyer from its current status ".
            "({$partRequest->status->value}) -- only once it is at the warehouse."
        );
    }

    public static function carrierAndTrackingRequired(): self
    {
        return new self('Shipping to the buyer needs both a carrier and a tracking number.');
    }
}
