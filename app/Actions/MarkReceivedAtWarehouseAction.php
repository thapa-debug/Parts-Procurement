<?php

namespace App\Actions;

use App\Enums\RequestStatus;
use App\Exceptions\WarehouseReceiptNotAllowedException;
use App\Models\PartRequest;
use Illuminate\Support\Facades\DB;

/**
 * The admin has the part in hand at the warehouse
 * (docs/prototype/fulfillment_shipment_spec.md §5): stamps
 * received_at_warehouse_at and moves the request to at_warehouse -- the
 * warm "needs action" state that cues shipping it on to the buyer.
 *
 * Allowed from:
 *   in_transit_to_us                     -- a vendor order, Leg 1 done
 *   ordered_to_vendor + is_url_sourced   -- the admin bought it from the
 *                                           reference URL; no vendor leg
 *
 * Guarded and idempotent: re-checked under a row lock, so a second submit
 * (or a racing tab) is refused once the status has moved on. Sends no
 * email: the vendor's page already reads 入荷済み, and the buyer still
 * sees "Preparing".
 */
class MarkReceivedAtWarehouseAction
{
    public function execute(PartRequest $partRequest): PartRequest
    {
        return DB::transaction(function () use ($partRequest) {
            $partRequest = PartRequest::query()->lockForUpdate()->findOrFail($partRequest->id);

            if (! self::canReceive($partRequest)) {
                throw WarehouseReceiptNotAllowedException::wrongStatus($partRequest);
            }

            $partRequest->update([
                'status' => RequestStatus::AtWarehouse,
                'received_at_warehouse_at' => now(),
            ]);

            activity()
                ->performedOn($partRequest)
                ->event('received_at_warehouse')
                ->withProperties(['is_url_sourced' => $partRequest->is_url_sourced])
                ->log('Part received at warehouse');

            return $partRequest->fresh();
        });
    }

    /**
     * The status rule on its own -- also used by the admin screen to decide
     * whether to offer the action at all.
     */
    public static function canReceive(PartRequest $partRequest): bool
    {
        return $partRequest->is_url_sourced
            ? $partRequest->status === RequestStatus::OrderedToVendor
            : $partRequest->status === RequestStatus::InTransitToUs;
    }
}
