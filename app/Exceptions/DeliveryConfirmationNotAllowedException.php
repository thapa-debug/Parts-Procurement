<?php

namespace App\Exceptions;

use App\Models\PartRequest;
use RuntimeException;

/**
 * Guards ConfirmDeliveryAction (fulfillment_shipment_spec.md §5). A refusal
 * writes nothing and notifies no one.
 */
class DeliveryConfirmationNotAllowedException extends RuntimeException
{
    /** Covers a second submit too: once delivered, the status has moved on. */
    public static function wrongStatus(PartRequest $partRequest): self
    {
        return new self(
            "Request {$partRequest->request_code} cannot be confirmed delivered from its current status ".
            "({$partRequest->status->value}) -- only once it has shipped to the buyer."
        );
    }
}
