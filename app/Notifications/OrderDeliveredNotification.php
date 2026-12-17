<?php

namespace App\Notifications;

use App\Models\PartRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells every admin an order is delivered and closed
 * (fulfillment_shipment_spec.md §8) -- fired once from
 * ConfirmDeliveryAction. The wording says whether the buyer confirmed
 * receipt or an admin marked it delivered on their behalf.
 *
 * Admin-facing, so the buyer's company name is fine to include (CLAUDE.md
 * §4). Nothing about the vendor is needed.
 *
 * Queuing: see QuotePresentedNotification's docblock -- viaConnections()
 * keeps the database channel synchronous while mail defers to a worker.
 */
class OrderDeliveredNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly PartRequest $partRequest,
        private readonly bool $byAdmin,
    ) {}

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
            'type' => 'order_delivered',
            'request_id' => $this->partRequest->id,
            'request_code' => $this->partRequest->request_code,
            'buyer_company_name' => $this->partRequest->buyer?->company_name,
            'confirmed_by' => $this->byAdmin ? 'admin' : 'buyer',
            'url' => route('admin.requests.show', $this->partRequest->id),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $request = $this->partRequest;
        $params = [
            'request_code' => $request->request_code,
            'part_name' => $request->part_name,
            'buyer_company_name' => $request->buyer?->company_name,
        ];

        return (new MailMessage)
            ->subject(__('notifications.mail.order_delivered.subject', $params))
            ->greeting(__('notifications.mail.order_delivered.title', $params))
            ->line(__($this->byAdmin ? 'notifications.mail.order_delivered.line_admin' : 'notifications.mail.order_delivered.line_buyer', $params))
            ->action(__('notifications.mail.order_delivered.action'), route('admin.requests.show', $request->id))
            ->line(__('notifications.mail.no_reply_notice'));
    }
}
