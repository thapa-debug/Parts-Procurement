<?php

namespace App\Actions;

use App\Enums\RequestStatus;
use App\Exceptions\ShipToBuyerNotAllowedException;
use App\Models\PartRequest;
use App\Notifications\OrderShippedNotification;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Leg 2 of fulfilment (docs/prototype/fulfillment_shipment_spec.md §5): the
 * admin ships the part from the warehouse to the buyer. Stamps
 * shipped_to_buyer_at, records buyer_carrier + buyer_tracking, and moves
 * the request at_warehouse -> shipped. $carrier is a
 * config('carriers.international') key or, for "Other", the typed name
 * (App\Support\Carrier::label() renders both).
 *
 * Guarded and idempotent: only from at_warehouse, re-checked under a row
 * lock so a second submit (or another admin's tab) is refused once it has
 * shipped. Any refusal writes nothing.
 *
 * Once committed, the buyer is told -- carrier and tracking number only
 * (OrderShippedNotification), never anything about the vendor leg.
 */
class ShipToBuyerAction
{
    public function execute(PartRequest $partRequest, string $carrier, string $tracking): PartRequest
    {
        $carrier = trim($carrier);
        $tracking = trim($tracking);

        if ($carrier === '' || $tracking === '') {
            throw ShipToBuyerNotAllowedException::carrierAndTrackingRequired();
        }

        $partRequest = DB::transaction(function () use ($partRequest, $carrier, $tracking) {
            $partRequest = PartRequest::query()->lockForUpdate()->findOrFail($partRequest->id);

            if ($partRequest->status !== RequestStatus::AtWarehouse) {
                throw ShipToBuyerNotAllowedException::wrongStatus($partRequest);
            }

            $partRequest->update([
                'status' => RequestStatus::Shipped,
                'shipped_to_buyer_at' => now(),
                'buyer_carrier' => $carrier,
                'buyer_tracking' => $tracking,
            ]);

            activity()
                ->performedOn($partRequest)
                ->event('shipped_to_buyer')
                ->withProperties(['carrier' => $carrier, 'tracking' => $tracking])
                ->log('Shipped to buyer');

            return $partRequest->fresh();
        });

        // Best-effort: a failed send must never undo the shipment record
        // (CLAUDE.md §10).
        try {
            $partRequest->buyer->user?->notify(new OrderShippedNotification($partRequest));
        } catch (Throwable $e) {
            report($e);
        }

        return $partRequest;
    }
}
