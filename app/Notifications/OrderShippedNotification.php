<?php

namespace App\Notifications;

use App\Models\PartRequest;
use App\Support\Carrier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the buyer their part is on its way (Leg 2,
 * fulfillment_shipment_spec.md §8) -- fired once from ShipToBuyerAction
 * after the shipment is recorded.
 *
 * Isolation (CLAUDE.md §4): only the request code, the part name, the
 * shipping method the buyer chose and Heiwa's own shipment to them
 * (buyer_carrier/buyer_tracking). Never the vendor, the vendor's leg
 * (vendor_carrier/vendor_tracking/invoice), cost or margin. toMail()
 * renders mail/buyer/order-shipped from plain strings built here, so no
 * model reaches the view.
 *
 * Queuing: see QuotePresentedNotification's docblock -- viaConnections()
 * keeps the database channel synchronous while mail defers to a worker.
 */
class OrderShippedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly PartRequest $partRequest) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * @return array<string, string|null>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync', 'mail' => null];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'order_shipped',
            'request_id' => $this->partRequest->id,
            'request_code' => $this->partRequest->request_code,
            'part_name' => $this->partRequest->part_name,
            'carrier' => Carrier::label($this->partRequest->buyer_carrier),
            'tracking' => $this->partRequest->buyer_tracking,
            'url' => route('buyer.requests.show', $this->partRequest->id),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $request = $this->partRequest;
        $params = [
            'request_code' => $request->request_code,
            'part_name' => $request->part_name,
        ];

        $rows = [[__('notifications.shipment_table.part'), (string) $request->part_name]];

        if ($request->shipping_method !== null) {
            $rows[] = [__('notifications.shipment_table.method'), __('enums.shipping_method.'.$request->shipping_method->value)];
        }

        $rows[] = [__('notifications.shipment_table.carrier'), (string) Carrier::label($request->buyer_carrier)];

        return (new MailMessage)
            ->subject(__('notifications.mail.order_shipped.subject', $params))
            ->greeting(__('notifications.mail.order_shipped.title', $params))
            ->action(__('notifications.mail.order_shipped.action'), route('buyer.requests.show', $request->id))
            ->markdown('mail.buyer.order-shipped', [
                'intro' => __('notifications.mail.order_shipped.intro', $params),
                'status' => __('notifications.mail.order_shipped.status'),
                'rows' => $rows,
                'trackingLabel' => __('notifications.shipment_table.tracking'),
                'tracking' => (string) $request->buyer_tracking,
                'note' => __('notifications.mail.order_shipped.tracking_note'),
            ]);
    }
}
