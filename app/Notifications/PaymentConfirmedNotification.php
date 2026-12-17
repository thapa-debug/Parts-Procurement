<?php

namespace App\Notifications;

use App\Models\PartRequest;
use App\Models\Payment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the buyer their payment is genuinely confirmed and the order is
 * moving forward -- fired only once a Payment row has actually reached
 * PaymentStatus::Confirmed (CLAUDE.md §6.3), never on the earlier
 * part_requests.status === paid alone (for a real Stripe charge those two
 * moments can be minutes apart -- see StripePaymentGateway's own
 * docblock). See SendPaymentConfirmedNotificationsAction, the single place
 * that constructs and sends this (and its admin counterpart,
 * PaymentConfirmedAdminNotification) for every confirmation path this app
 * has: the stub gateway (CheckoutAction, synchronous), Stripe
 * (ConfirmStripePaymentAction, webhook-only), and a 無償 free order
 * (ConfirmFreeOrderAction, ¥0).
 *
 * Isolation (CLAUDE.md §4): buyer-facing, so only the buyer's own figures
 * (part price, shipping and the amount paid -- or nothing for a free order)
 * and their own request code are included -- no vendor identity, no
 * cost_price, nothing about who will fulfil the order. toMail() renders
 * mail/buyer/payment-confirmed with those figures as plain strings.
 *
 * `type` (and which `notifications.mail.*` copy toMail() uses) branches on
 * $partRequest->is_free rather than one type string trying to read
 * correctly for both cases -- the same "two sibling paths, never one
 * shared path with a flag" discipline CheckoutAction/ConfirmFreeOrderAction
 * already follow (CLAUDE.md §8), applied to notification copy instead of
 * code.
 *
 * Queuing: see QuotePresentedNotification's docblock -- viaConnections()
 * forces the database channel through the 'sync' connection regardless of
 * the app's configured queue connection, while mail defers to a real
 * worker.
 */
class PaymentConfirmedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly Payment $payment) {}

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
        $partRequest = $this->payment->partRequest;

        return [
            'type' => $partRequest->is_free ? 'payment_confirmed_free' : 'payment_confirmed',
            'request_id' => $partRequest->id,
            'request_code' => $partRequest->request_code,
            'amount' => $this->payment->amount,
            'url' => route('buyer.requests.show', $partRequest->id),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $partRequest = $this->payment->partRequest;
        $requestCode = $partRequest->request_code;
        $url = route('buyer.requests.show', $partRequest->id);

        // Free order: no payment amounts at all -- a confirmation line, never
        // a ¥0 table.
        if ($partRequest->is_free) {
            return (new MailMessage)
                ->subject(__('notifications.mail.payment_confirmed_free.subject', ['request_code' => $requestCode]))
                ->greeting(__('notifications.mail.payment_confirmed_free.title', ['request_code' => $requestCode]))
                ->action(__('notifications.mail.payment_confirmed_free.action'), $url)
                ->markdown('mail.buyer.payment-confirmed', [
                    'intro' => __('notifications.mail.payment_confirmed_free.intro', ['request_code' => $requestCode]),
                    'status' => __('notifications.mail.payment_confirmed_free.status'),
                    'rows' => [],
                    'total' => null,
                    'confirmationLine' => __('notifications.mail.payment_confirmed_free.line', ['request_code' => $requestCode]),
                    // No payment, so no receipt.
                    'receiptUrl' => null,
                ]);
        }

        return (new MailMessage)
            ->subject(__('notifications.mail.payment_confirmed.subject', ['request_code' => $requestCode]))
            ->greeting(__('notifications.mail.payment_confirmed.title', ['request_code' => $requestCode]))
            ->action(__('notifications.mail.payment_confirmed.action'), $url)
            ->markdown('mail.buyer.payment-confirmed', [
                'intro' => __('notifications.mail.payment_confirmed.intro', ['request_code' => $requestCode]),
                'status' => __('notifications.mail.payment_confirmed.status'),
                'rows' => $this->buyerSummaryRows($partRequest),
                'total' => [__('notifications.payment_table.total'), self::yen($this->payment->amount)],
                'confirmationLine' => null,
                'receiptUrl' => route('buyer.requests.receipt', $partRequest->id),
            ]);
    }

    /**
     * The buyer's own figures only: the snapshotted buyer_price and
     * shipping_fee (CLAUDE.md §6.2) -- never cost_price, the rate/margin, or
     * anything about the vendor. The total row is the amount actually paid
     * (the Payment row), added by toMail().
     *
     * @return list<array{0: string, 1: string}>
     */
    private function buyerSummaryRows(PartRequest $partRequest): array
    {
        $rows = [[__('notifications.payment_table.part_price'), self::yen((int) $partRequest->buyer_price)]];

        if ($partRequest->shipping_fee !== null) {
            $rows[] = [
                $partRequest->shipping_method !== null
                    ? __('notifications.payment_table.shipping_with_method', ['method' => __('enums.shipping_method.'.$partRequest->shipping_method->value)])
                    : __('notifications.payment_table.shipping'),
                self::yen((int) $partRequest->shipping_fee),
            ];
        }

        return $rows;
    }

    private static function yen(int $amount): string
    {
        return '¥'.number_format($amount);
    }
}
