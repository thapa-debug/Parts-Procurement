<?php

namespace App\Notifications;

use App\Models\PartRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notifies every admin user that a buyer picked (or re-picked) one of their
 * presented quotes -- fired from SelectQuoteAction, sent to all admins at
 * once via Notification::send(). Phase 3 Slice 2: mail alongside the
 * existing database (in-app) channel.
 *
 * No isolation concern: admin-facing, so the buyer's identity and the
 * snapshotted buyer_price are both fine to include (CLAUDE.md §4).
 * Deliberately does not resolve which vendor was picked -- the admin can
 * see that from the request detail page the link points to. Applies to
 * both channels equally -- toMail() below carries the same content as
 * toArray().
 *
 * Queuing: see QuotePresentedNotification's docblock -- viaConnections()
 * forces the database channel through the 'sync' connection regardless of
 * the app's configured queue connection, while mail defers to a real
 * worker.
 */
class QuoteSelectedNotification extends Notification implements ShouldQueue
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
            'type' => 'quote_selected',
            'request_id' => $this->partRequest->id,
            'request_code' => $this->partRequest->request_code,
            'buyer_company_name' => $this->partRequest->buyer->company_name,
            'buyer_price' => $this->partRequest->buyer_price,
            'url' => route('admin.requests.show', $this->partRequest->id),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $buyerCompanyName = $this->partRequest->buyer->company_name;
        $requestCode = $this->partRequest->request_code;
        $buyerPrice = number_format($this->partRequest->buyer_price);

        return (new MailMessage)
            ->subject(__('notifications.mail.quote_selected.subject', ['buyer_company_name' => $buyerCompanyName]))
            ->greeting(__('notifications.mail.quote_selected.title', ['request_code' => $requestCode]))
            ->line(__('notifications.mail.quote_selected.line', [
                'buyer_company_name' => $buyerCompanyName,
                'request_code' => $requestCode,
                'buyer_price' => $buyerPrice,
            ]))
            ->action(__('notifications.mail.quote_selected.action'), route('admin.requests.show', $this->partRequest->id))
            ->line(__('notifications.mail.no_reply_notice'));
    }
}
