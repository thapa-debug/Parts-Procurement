<?php

namespace App\Notifications;

use App\Models\PartRequest;
use App\Support\Carrier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells every admin the confirmed vendor has sent the part to Heiwa
 * (Leg 1, fulfillment_shipment_spec.md §8) -- fired once from
 * MarkVendorShippedAction after the shipment is recorded. Two wordings:
 * shipped (carrier + tracking) or handed over in person (neither).
 *
 * Admin-facing, so the vendor's name is fine to include (CLAUDE.md §4).
 * Nothing about the buyer is needed or included.
 *
 * Queuing: see QuotePresentedNotification's docblock -- viaConnections()
 * keeps the database channel synchronous while mail defers to a worker.
 */
class VendorShippedNotification extends Notification implements ShouldQueue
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
            'type' => $this->type(),
            'request_id' => $this->partRequest->id,
            'request_code' => $this->partRequest->request_code,
            'vendor_company_name' => $this->partRequest->confirmedVendor?->company_name,
            'carrier' => Carrier::label($this->partRequest->vendor_carrier),
            'tracking' => $this->partRequest->vendor_tracking,
            'url' => route('admin.requests.show', $this->partRequest->id),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $request = $this->partRequest;
        $key = 'notifications.mail.'.$this->type();
        $params = [
            'request_code' => $request->request_code,
            'part_name' => $request->part_name,
            'vendor_company_name' => $request->confirmedVendor?->company_name,
            'carrier' => Carrier::label($request->vendor_carrier),
            'tracking' => $request->vendor_tracking,
        ];

        $mail = (new MailMessage)
            ->subject(__($key.'.subject', $params))
            ->greeting(__($key.'.title', $params))
            ->line(__($key.'.line', $params));

        if ($this->type() === 'vendor_shipped') {
            $mail->line(__($key.'.tracking', $params));
        }

        return $mail
            ->line(__($request->vendor_invoice_path ? 'notifications.vendor_invoice.uploaded' : 'notifications.vendor_invoice.none'))
            ->action(__($key.'.action'), route('admin.requests.show', $request->id))
            ->line(__('notifications.mail.no_reply_notice'));
    }

    private function type(): string
    {
        return $this->partRequest->vendor_tracking === null ? 'vendor_handed_over' : 'vendor_shipped';
    }
}
