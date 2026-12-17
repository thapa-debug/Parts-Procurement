<?php

namespace App\Actions;

use App\Enums\RequestStatus;
use App\Exceptions\DeliveryConfirmationNotAllowedException;
use App\Models\PartRequest;
use App\Models\User;
use App\Notifications\OrderDeliveredNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * The last step of fulfilment (docs/prototype/fulfillment_shipment_spec.md
 * §5): the part has reached the buyer. Stamps delivered_at and moves the
 * request shipped -> received, which closes the order.
 *
 * Done by the buyer who owns the request ("Confirm receipt"), or by an
 * admin as an override for a buyer who never confirms -- who may call it
 * is PartRequestPolicy::confirmDelivery(); $confirmedBy is recorded so the
 * activity log and the admin notification say which it was.
 *
 * Guarded and idempotent: only from shipped, re-checked under a row lock so
 * a second click (or the buyer and an admin at once) is refused once it is
 * delivered. Any refusal writes nothing. Once committed, every admin is
 * told the order is closed.
 */
class ConfirmDeliveryAction
{
    public function execute(PartRequest $partRequest, User $confirmedBy): PartRequest
    {
        $byAdmin = $confirmedBy->isAdmin();

        $partRequest = DB::transaction(function () use ($partRequest, $byAdmin) {
            $partRequest = PartRequest::query()->lockForUpdate()->findOrFail($partRequest->id);

            if ($partRequest->status !== RequestStatus::Shipped) {
                throw DeliveryConfirmationNotAllowedException::wrongStatus($partRequest);
            }

            $partRequest->update([
                'status' => RequestStatus::Received,
                'delivered_at' => now(),
            ]);

            activity()
                ->performedOn($partRequest)
                ->event('delivered')
                ->withProperties(['confirmed_by' => $byAdmin ? 'admin' : 'buyer'])
                ->log($byAdmin ? 'Marked delivered by admin (override)' : 'Delivery confirmed by buyer');

            return $partRequest->fresh();
        });

        // Best-effort: a failed send must never undo the delivery record
        // (CLAUDE.md §10).
        try {
            Notification::send(User::query()->admins()->get(), new OrderDeliveredNotification($partRequest, $byAdmin));
        } catch (Throwable $e) {
            report($e);
        }

        return $partRequest;
    }
}
