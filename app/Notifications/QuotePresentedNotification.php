<?php

namespace App\Notifications;

use App\Models\PartRequest;
use App\Models\PresentedQuote;
use App\Models\VendorResponse;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notifies the buyer that new quotes are available -- fired ONCE per
 * presentation batch from PresentQuoteAction (executeBatch(), or execute()
 * as a batch of one), never once per quote: presenting three options at
 * once sends one email and stores one in-app record. Phase 3 Slice 2: mail
 * alongside the existing database (in-app) channel.
 *
 * $presentedQuotes are the quotes presented in this batch. The in-app
 * record summarises them (option_count, and buyer_price = the lowest price
 * in the batch, which for a batch of one is simply that quote's price, the
 * same shape records had before batching). The email's table lists every
 * option presented on the request so far, so the buyer sees the full
 * choice, not only the newest additions.
 *
 * Isolation (CLAUDE.md §4): carries only the request and the snapshotted,
 * already-marked-up buyer_price (CLAUDE.md §6.2) -- never the vendor's
 * identity, cost_price, or the underlying vendor_response/vendor_id, the
 * same allowlist discipline as Buyer\RequestDetail::presentedQuoteOptions().
 * Applies to both channels equally. toMail() renders the shared buyer
 * quote view (mail/buyer/quote-ready) with a details table of every option
 * presented on the request so far -- one row per option, built from an
 * explicit column allowlist (buyerSafeOptionRows()): the option number, the
 * grade and the marked-up buyer_price. The view only ever receives those
 * strings, never a model.
 *
 * Queuing: implements ShouldQueue so the (slow, external) mail send never
 * blocks the request, but viaConnections() forces the database channel
 * through the 'sync' connection regardless of the app's configured queue
 * connection -- CLAUDE.md's "in-app notifications must stay synchronous"
 * requirement -- while mail (connection left null, i.e. "use the app's
 * default queue connection") gets deferred to a real worker. This is the
 * one Laravel mechanism that lets a single notification queue some
 * channels and not others; see NotificationSender::queueNotification(),
 * which dispatches one SendQueuedNotifications job per channel, each free
 * to pick its own connection.
 */
class QuotePresentedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  Collection<int, PresentedQuote>  $presentedQuotes  the batch; never empty
     */
    public function __construct(
        private readonly PartRequest $partRequest,
        private readonly Collection $presentedQuotes,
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
            'type' => 'quote_presented',
            'request_id' => $this->partRequest->id,
            'request_code' => $this->partRequest->request_code,
            'option_count' => $this->presentedQuotes->count(),
            'buyer_price' => (int) $this->presentedQuotes->min('buyer_price'),
            'url' => route('buyer.requests.show', $this->partRequest->id),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $requestCode = $this->partRequest->request_code;
        $rows = $this->buyerSafeOptionRows();

        return (new MailMessage)
            ->subject(__('notifications.mail.quote_presented.subject', ['request_code' => $requestCode]))
            ->greeting(__('notifications.mail.quote_presented.title', ['request_code' => $requestCode]))
            ->action(__('notifications.mail.quote_presented.action'), route('buyer.requests.show', $this->partRequest->id))
            ->markdown('mail.buyer.quote-ready', [
                'intro' => __('notifications.mail.quote_presented.intro', ['request_code' => $requestCode]),
                'status' => trans_choice('notifications.mail.quote_presented.status', count($rows), ['count' => count($rows)]),
                'columns' => [__('notifications.quote_table.option'), __('notifications.quote_table.grade'), __('notifications.quote_table.price')],
                'alignments' => ['left', 'left', 'right'],
                'rows' => $rows,
                'notes' => [],
                'closingLines' => [],
            ]);
    }

    /**
     * One row per option presented on this request, numbered in presentation
     * order like the buyer's request page. Explicit column allowlist (the same
     * one as Buyer\RequestDetail::presentedQuoteOptions()): buyer_price/is_free
     * from presented_quotes, quality_rank alone from vendor_responses -- never
     * cost_price, vendor_id or anything about the vendor.
     *
     * Presenting is final (CLAUDE.md §6.5), so a listed option can't vanish
     * before the buyer reads it.
     *
     * @return list<list<string>>
     */
    private function buyerSafeOptionRows(): array
    {
        $presentedQuotes = PresentedQuote::query()
            ->where('part_request_id', $this->partRequest->id)
            ->orderBy('id')
            ->get(['id', 'vendor_response_id', 'buyer_price', 'is_free']);

        $ranks = VendorResponse::query()
            ->whereIn('id', $presentedQuotes->pluck('vendor_response_id'))
            ->pluck('quality_rank', 'id');

        return $presentedQuotes->values()
            ->map(fn (PresentedQuote $quote, int $index): array => [
                __('notifications.quote_table.option_number', ['number' => $index + 1]),
                $ranks[$quote->vendor_response_id] !== null
                    ? strtoupper($ranks[$quote->vendor_response_id]->value)
                    : __('notifications.quote_table.no_grade'),
                $quote->is_free
                    ? __('notifications.quote_table.free')
                    : '¥'.number_format($quote->buyer_price),
            ])
            ->all();
    }
}
