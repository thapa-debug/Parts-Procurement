<?php

namespace App\Exceptions;

use App\Enums\DeliveryMethod;
use App\Models\PartRequest;
use RuntimeException;

/**
 * Guards MarkVendorShippedAction -- Leg 1 of fulfilment, the vendor getting
 * the part to Heiwa (docs/prototype/fulfillment_shipment_spec.md §5).
 * Every refusal writes nothing: no status change, no stored invoice.
 */
class VendorShipmentNotAllowedException extends RuntimeException
{
    /** A URL-sourced order has no vendor leg; the admin receives it directly. */
    public static function isUrlSourced(PartRequest $partRequest): self
    {
        return new self(
            "Request {$partRequest->request_code} is sourced from its reference URL -- it has no vendor to ship it."
        );
    }

    public static function notConfirmedVendor(PartRequest $partRequest): self
    {
        return new self(
            "Only the vendor request {$partRequest->request_code} was confirmed to can mark it shipped."
        );
    }

    /** Covers a second submit too: once shipped, the status has moved on. */
    public static function wrongStatus(PartRequest $partRequest): self
    {
        return new self(
            "Request {$partRequest->request_code} cannot be marked shipped from its current status ".
            "({$partRequest->status->value}) -- only an order confirmed to the vendor, not yet shipped, can."
        );
    }

    /** Hand-over vs ship must match the vendor's own delivery_method. */
    public static function methodNotAllowed(DeliveryMethod $deliveryMethod, bool $handedOver): self
    {
        $attempt = $handedOver ? 'hand the part over in person' : 'ship the part';

        return new self("A vendor whose delivery method is '{$deliveryMethod->value}' cannot {$attempt}.");
    }

    public static function carrierAndTrackingRequired(): self
    {
        return new self('A shipped part needs both a carrier and a tracking number.');
    }
}
