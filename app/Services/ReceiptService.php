<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\PartRequest;
use App\Models\Payment;
use App\Models\VendorResponse;
use RuntimeException;

/**
 * The buyer's payment receipt (PDF): whether a request has one, its
 * number, and the HTML that ReceiptController turns into the PDF.
 *
 * A receipt exists only for a real, confirmed payment: the request has
 * been paid (hasBeenPaid()), it isn't a 無償 (free) order, and it has a
 * confirmed payment with money in it. A free order's ¥0 'waived' payment
 * row is a gate marker, not a payment -- it never gets a receipt.
 *
 * Isolation (CLAUDE.md §4): html() hands the view plain strings built from
 * buyer-facing columns only -- buyer_price, shipping_method/fee, the
 * shipping snapshot, the buyer's own company name and email, the payment
 * amount and date, and the grade (which the buyer already saw on the
 * quote). Never cost_price, the rate/margin, or anything about the
 * vendor. No model is passed to the view.
 *
 * The issuer block (company name, address, registration number, contact
 * email, logo) comes from the admin Settings page via CompanyBranding.
 *
 * Receipt number: HP-{year paid}-{payment id, 6 digits}. Stable (the same
 * receipt always has the same number) and unique (one row per payment),
 * but NOT gapless: payment ids also count pending/failed and free-order
 * rows. If the client needs strictly sequential numbering for tax, that
 * needs its own counter -- a small follow-up.
 */
class ReceiptService
{
    public function __construct(private readonly CompanyBranding $branding) {}

    /**
     * The confirmed payment this request's receipt is for, or null when it
     * has no receipt.
     */
    public function payment(PartRequest $partRequest): ?Payment
    {
        if ($partRequest->is_free || ! $partRequest->hasBeenPaid()) {
            return null;
        }

        return $partRequest->payments()
            ->where('status', PaymentStatus::Confirmed)
            ->where('amount', '>', 0)
            ->whereNotNull('paid_at')
            ->latest('paid_at')
            ->first();
    }

    public function number(Payment $payment): string
    {
        return sprintf('HP-%s-%06d', $payment->paid_at?->format('Y'), $payment->id);
    }

    public function filename(Payment $payment): string
    {
        return 'receipt-'.$this->number($payment).'.pdf';
    }

    /**
     * The receipt's HTML -- exactly what goes into the PDF.
     */
    public function html(PartRequest $partRequest): string
    {
        $payment = $this->payment($partRequest)
            ?? throw new RuntimeException("Request {$partRequest->request_code} has no payment receipt.");

        return view('pdf.receipt', $this->data($partRequest, $payment))->render();
    }

    /**
     * @return array<string, mixed>
     */
    private function data(PartRequest $partRequest, Payment $payment): array
    {
        $yen = fn (int $amount): string => '¥'.number_format($amount);
        $partPrice = (int) $partRequest->buyer_price;
        $shippingFee = (int) $partRequest->shipping_fee;

        $vehicle = trim(implode(' ', array_filter([$partRequest->maker?->name, $partRequest->car_model])));

        // No quantity on a request: one part per order.
        $lines = [[
            'item' => (string) $partRequest->part_name,
            'detail' => implode(' · ', array_filter([$vehicle, $this->grade($partRequest)])),
            'quantity' => 1,
            'price' => $yen($partPrice),
            'amount' => $yen($partPrice),
        ]];

        if ($partRequest->shipping_method !== null) {
            $lines[] = [
                'item' => __('receipt.shipping_line', ['method' => __('enums.shipping_method.'.$partRequest->shipping_method->value)]),
                'detail' => '',
                'quantity' => 1,
                'price' => $yen($shippingFee),
                'amount' => $yen($shippingFee),
            ];
        }

        $address = array_values(array_filter([
            $partRequest->shipping_recipient_name,
            $partRequest->shipping_address_line1,
            $partRequest->shipping_address_line2,
            implode(', ', array_filter([$partRequest->shipping_city, $partRequest->shipping_state, $partRequest->shipping_postal_code])),
            $partRequest->shipping_country,
        ]));

        $companyAddress = $this->branding->address();

        return [
            'companyName' => $this->branding->name(),
            'companyAddress' => $companyAddress === null ? [] : preg_split('/\R/', $companyAddress),
            'registrationNumber' => $this->branding->registrationNumber(),
            'contactEmail' => $this->branding->contactEmail(),
            'logo' => $this->branding->logoDataUri(),
            'receiptNumber' => $this->number($payment),
            'issuedOn' => now()->format('Y-m-d'),
            'buyerCompany' => (string) $partRequest->buyer?->company_name,
            'buyerEmail' => (string) $partRequest->buyer?->user?->email,
            'buyerAddress' => $address,
            'requestCode' => (string) $partRequest->request_code,
            'partDescription' => implode(' · ', array_filter([(string) $partRequest->part_name, $vehicle])),
            'lines' => $lines,
            'subtotal' => $yen($partPrice + $shippingFee),
            // Consumption tax isn't charged yet (CLAUDE.md §14 Phase 4), so
            // there is no tax row; the total is what the buyer actually paid.
            'total' => $yen((int) $payment->amount),
            'paidOn' => $payment->paid_at?->format('Y-m-d H:i'),
            'paymentMethod' => __('receipt.payment_method.'.($payment->gateway === 'stripe' ? 'stripe' : 'card')),
            'portalUrl' => (string) config('app.url'),
        ];
    }

    /**
     * "Grade A (Good used)" for the selected vendor quote, read on its own
     * -- only quality_rank, nothing else from the vendor's response. None
     * for a URL-sourced order (no vendor quote).
     */
    private function grade(PartRequest $partRequest): ?string
    {
        if ($partRequest->selected_response_id === null) {
            return null;
        }

        $rank = VendorResponse::query()->whereKey($partRequest->selected_response_id)->first(['id', 'quality_rank'])?->quality_rank;

        return $rank === null ? null : __('receipt.grade', [
            'rank' => strtoupper($rank->value),
            'label' => __('ui.rank.'.$rank->value),
        ]);
    }
}
