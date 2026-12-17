<?php

namespace App\Actions;

use App\Enums\RequestStatus;
use App\Exceptions\VendorShipmentNotAllowedException;
use App\Models\PartRequest;
use App\Models\User;
use App\Models\VendorProfile;
use App\Notifications\VendorShippedNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Leg 1 of fulfilment (docs/prototype/fulfillment_shipment_spec.md §5): the
 * confirmed vendor tells us the part is on its way to Heiwa -- either
 * shipped (carrier + tracking number) or handed over in person, which one
 * being allowed by the vendor's own delivery_method:
 *
 *   carry   -> hand-over only (no carrier/tracking)
 *   deliver -> ship only (carrier + tracking required)
 *   both    -> the vendor picks, per order
 *
 * Moves the request ordered_to_vendor -> in_transit_to_us and stamps
 * vendor_shipped_at. A hand-over leaves vendor_carrier/vendor_tracking
 * null -- that's how it reads back as "handed over". $carrier is either a
 * key from config('carriers.domestic') or, for "Other", the typed name
 * (App\Support\Carrier::label() renders both).
 *
 * The vendor's invoice is optional (§6). It's stored on the default --
 * private, S3 in production -- disk under vendor-invoices/, and only ever
 * served through VendorInvoiceController to the admin or this vendor.
 *
 * Guarded and idempotent: only the confirmed vendor, only from
 * ordered_to_vendor (so a second submit is refused), never on a
 * URL-sourced order. The status is re-checked under a row lock so two
 * submits racing each other can't both pass. Any refusal writes nothing.
 */
class MarkVendorShippedAction
{
    public function execute(
        PartRequest $partRequest,
        VendorProfile $vendor,
        bool $handedOver,
        ?string $carrier = null,
        ?string $tracking = null,
        ?UploadedFile $invoice = null,
    ): PartRequest {
        $this->guard($partRequest, $vendor);

        $deliveryMethod = $vendor->delivery_method;
        $allowed = $handedOver ? $deliveryMethod->allowsHandOver() : $deliveryMethod->allowsShipping();

        if (! $allowed) {
            throw VendorShipmentNotAllowedException::methodNotAllowed($deliveryMethod, $handedOver);
        }

        $carrier = $handedOver ? null : trim((string) $carrier);
        $tracking = $handedOver ? null : trim((string) $tracking);

        if (! $handedOver && ($carrier === '' || $tracking === '')) {
            throw VendorShipmentNotAllowedException::carrierAndTrackingRequired();
        }

        $invoicePath = $invoice?->store('vendor-invoices', config('filesystems.default'));

        try {
            DB::transaction(function () use ($partRequest, $vendor, $handedOver, $carrier, $tracking, $invoicePath) {
                // Re-read under a lock: a double-click or a second tab
                // must not ship the same order twice.
                $locked = PartRequest::query()->lockForUpdate()->findOrFail($partRequest->id);
                $this->guard($locked, $vendor);

                $locked->update([
                    'status' => RequestStatus::InTransitToUs,
                    'vendor_shipped_at' => now(),
                    'vendor_carrier' => $carrier,
                    'vendor_tracking' => $tracking,
                    'vendor_invoice_path' => $invoicePath,
                ]);

                activity()
                    ->performedOn($locked)
                    ->event('vendor_shipped')
                    ->withProperties([
                        'vendor_id' => $vendor->id,
                        'handed_over' => $handedOver,
                        'carrier' => $carrier,
                        'tracking' => $tracking,
                        'invoice_uploaded' => $invoicePath !== null,
                    ])
                    ->log($handedOver ? 'Vendor handed the part over' : 'Vendor shipped the part');
            });
        } catch (Throwable $e) {
            // Nothing was recorded, so don't leave an orphaned file behind.
            if ($invoicePath !== null) {
                Storage::disk(config('filesystems.default'))->delete($invoicePath);
            }

            throw $e;
        }

        $partRequest = $partRequest->fresh();

        // Best-effort: a failed send must never undo the shipment record
        // (CLAUDE.md §10).
        try {
            Notification::send(User::query()->admins()->get(), new VendorShippedNotification($partRequest));
        } catch (Throwable $e) {
            report($e);
        }

        return $partRequest;
    }

    private function guard(PartRequest $partRequest, VendorProfile $vendor): void
    {
        if ($partRequest->is_url_sourced) {
            throw VendorShipmentNotAllowedException::isUrlSourced($partRequest);
        }

        if ($partRequest->confirmed_vendor_id === null || $partRequest->confirmed_vendor_id !== $vendor->id) {
            throw VendorShipmentNotAllowedException::notConfirmedVendor($partRequest);
        }

        if ($partRequest->status !== RequestStatus::OrderedToVendor) {
            throw VendorShipmentNotAllowedException::wrongStatus($partRequest);
        }
    }
}
