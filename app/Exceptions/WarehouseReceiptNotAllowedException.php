<?php

namespace App\Exceptions;

use App\Models\PartRequest;
use RuntimeException;

/**
 * Guards MarkReceivedAtWarehouseAction (fulfillment_shipment_spec.md §5).
 * A refusal writes nothing.
 */
class WarehouseReceiptNotAllowedException extends RuntimeException
{
    /** Covers a second submit too: once received, the status has moved on. */
    public static function wrongStatus(PartRequest $partRequest): self
    {
        $expected = $partRequest->is_url_sourced ? 'ordered_to_vendor' : 'in_transit_to_us';

        return new self(
            "Request {$partRequest->request_code} cannot be marked received at the warehouse from its current status ".
            "({$partRequest->status->value}) -- only from {$expected}."
        );
    }
}
