<?php

namespace App\Notifications;

use App\Models\PartRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notifies the buyer that their URL-sourced request has a price
 * (SetUrlPriceAction) -- the reference-URL flow's counterpart of
 * QuotePresentedNotification. It has its own buyer-friendly wording
 * (notifications.*.quote_ready): the part is priced and ready to buy, and
 * once paid it will be ordered and shipped. The wording never says how the
 * part was sourced -- the buyer only learns that it is ready to purchase.
 *
 * Isolation (CLAUDE.md §4): carries only the request and the marked-up
 * buyer_price -- never cost_price, the rate/margin, or the weight/shipping
 * override, on either channel. toMail() renders the shared buyer quote view
 * (mail/buyer/quote-ready) with a one-row details table: the part name and
 * the marked-up price. Same queue split as
 * QuotePresentedNotification: database synchronous, mail queued.
 */
class UrlQuotePricedNotification extends Notification implements ShouldQueue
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
            'type' => 'quote_ready',
            'request_id' => $this->partRequest->id,
            'request_code' => $this->partRequest->request_code,
            'part_name' => $this->partRequest->part_name,
            'buyer_price' => $this->partRequest->buyer_price,
            'url' => route('buyer.requests.show', $this->partRequest->id),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = [
            'request_code' => $this->partRequest->request_code,
            'part_name' => $this->partRequest->part_name,
            'buyer_price' => number_format((int) $this->partRequest->buyer_price),
        ];

        return (new MailMessage)
            ->subject(__('notifications.mail.quote_ready.subject', $params))
            ->greeting(__('notifications.mail.quote_ready.title', $params))
            ->action(__('notifications.mail.quote_ready.action'), route('buyer.requests.show', $this->partRequest->id))
            ->markdown('mail.buyer.quote-ready', [
                'intro' => __('notifications.mail.quote_ready.intro', $params),
                'status' => __('notifications.mail.quote_ready.status'),
                'columns' => [__('notifications.quote_table.part'), __('notifications.quote_table.price')],
                'alignments' => ['left', 'right'],
                'rows' => [[(string) $this->partRequest->part_name, '¥'.$params['buyer_price']]],
                'notes' => [__('notifications.mail.quote_ready.shipping_note'), __('notifications.mail.quote_ready.next_steps')],
                'closingLines' => [__('notifications.mail.quote_ready.after_payment')],
            ]);
    }
}
