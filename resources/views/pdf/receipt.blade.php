{{--
    Buyer payment receipt, rendered to PDF by dompdf (ReceiptController via
    App\Services\ReceiptService::html()). dompdf speaks CSS 2.1 only: tables
    for layout, no flex/grid, plain hex colours (the design tokens: brand
    #2954a6, ink #0f172a, muted #64748b, lines #e2e8f0).
    DejaVu Sans is dompdf's bundled font and has the ¥ sign.

    The logo is a data: URI (CompanyBranding::logoDataUri()), so dompdf
    never fetches anything. No logo -> the company name stands in for it.

    Isolation (CLAUDE.md §4): only prints the strings ReceiptService hands
    it -- buyer-facing figures and the buyer's own details. Never cost,
    margin or vendor. Don't pass a model in here.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="utf-8">
<title>{{ __('receipt.title') }} {{ $receiptNumber }}</title>
<style>
    @page { margin: 0; }
    body { margin: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #0f172a; line-height: 1.45; }
    .accent { height: 5px; background: #2954a6; }
    .page { padding: 34px 48px 0; }
    table { border-collapse: collapse; }
    .header { width: 100%; }
    .header td { vertical-align: top; padding: 0; }
    .logo { max-height: 52px; max-width: 200px; margin-bottom: 10px; }
    .company-name { font-size: 15pt; font-weight: bold; color: #2954a6; letter-spacing: -0.2px; margin-bottom: 6px; }
    .company-line { color: #475569; font-size: 8.5pt; }
    .company-line strong { color: #0f172a; font-size: 9.5pt; }
    .doc-title { font-size: 20pt; font-weight: bold; text-align: right; letter-spacing: -0.3px; }
    .facts { margin-left: auto; margin-top: 8px; }
    .facts td { padding: 2px 0 2px 16px; text-align: right; }
    .label { color: #64748b; font-size: 7.5pt; text-transform: uppercase; letter-spacing: 0.7px; }
    .mono { font-family: 'DejaVu Sans Mono', monospace; }
    .rule { border-top: 1px solid #e2e8f0; margin: 26px 0 20px; }
    .columns { width: 100%; }
    .columns td { vertical-align: top; padding: 0 18px 0 0; width: 33.33%; }
    .columns .label { margin-bottom: 6px; }
    .kv td { padding: 1px 10px 1px 0; vertical-align: top; width: auto; }
    .kv .k { color: #64748b; white-space: nowrap; }
    .items { width: 100%; margin-top: 28px; }
    .items th { color: #64748b; font-size: 7.5pt; font-weight: normal; text-transform: uppercase; letter-spacing: 0.7px; text-align: left; padding: 0 10px 8px; border-bottom: 1.5px solid #0f172a; }
    .items td { padding: 10px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
    .items .num { text-align: right; white-space: nowrap; }
    .items .qty { text-align: center; width: 8%; }
    .items .money { width: 18%; }
    .detail { color: #64748b; font-size: 8pt; margin-top: 2px; }
    .totals { width: 44%; margin-left: auto; margin-top: 10px; }
    .totals td { padding: 5px 10px; }
    .totals .num { text-align: right; white-space: nowrap; }
    .totals .grand td { border-top: 1.5px solid #0f172a; font-weight: bold; font-size: 11pt; padding-top: 8px; }
    .note { color: #64748b; font-size: 8pt; margin-top: 14px; text-align: right; }
    .footer { position: fixed; bottom: 0; left: 0; right: 0; padding: 16px 48px 24px; border-top: 1px solid #e2e8f0; color: #64748b; font-size: 8pt; text-align: center; }
    .footer strong { color: #0f172a; font-size: 9pt; }
</style>
</head>
<body>
    <div class="accent"></div>

    <div class="page">
        <table class="header">
            <tr>
                <td style="width: 60%;">
                    @if ($logo)
                        <img class="logo" src="{{ $logo }}" alt="{{ $companyName }}">
                        <div class="company-line"><strong>{{ $companyName }}</strong></div>
                    @else
                        <div class="company-name">{{ $companyName }}</div>
                    @endif
                    @foreach ($companyAddress as $line)
                        <div class="company-line">{{ $line }}</div>
                    @endforeach
                    @if ($registrationNumber)
                        <div class="company-line">{{ __('receipt.registration', ['number' => $registrationNumber]) }}</div>
                    @endif
                </td>
                <td>
                    <div class="doc-title">{{ __('receipt.title') }}</div>
                    <table class="facts">
                        <tr>
                            <td class="label">{{ __('receipt.receipt_number') }}</td>
                            <td class="mono">{{ $receiptNumber }}</td>
                        </tr>
                        <tr>
                            <td class="label">{{ __('receipt.issued_on') }}</td>
                            <td>{{ $issuedOn }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <div class="rule"></div>

        <table class="columns">
            <tr>
                <td>
                    <div class="label">{{ __('receipt.bill_to') }}</div>
                    <div><strong>{{ $buyerCompany }}</strong></div>
                    @if ($buyerEmail !== '')
                        <div>{{ $buyerEmail }}</div>
                    @endif
                    @foreach ($buyerAddress as $line)
                        <div>{{ $line }}</div>
                    @endforeach
                </td>
                <td>
                    <div class="label">{{ __('receipt.details') }}</div>
                    <table class="kv">
                        <tr>
                            <td class="k">{{ __('receipt.order_reference') }}</td>
                            <td class="mono">{{ $requestCode }}</td>
                        </tr>
                        <tr>
                            <td class="k">{{ __('receipt.part') }}</td>
                            <td>{{ $partDescription }}</td>
                        </tr>
                    </table>
                </td>
                <td>
                    <div class="label">{{ __('receipt.payment') }}</div>
                    <table class="kv">
                        <tr>
                            <td class="k">{{ __('receipt.paid_on') }}</td>
                            <td>{{ $paidOn }}</td>
                        </tr>
                        <tr>
                            <td class="k">{{ __('receipt.amount_paid') }}</td>
                            <td><strong>{{ $total }}</strong></td>
                        </tr>
                        <tr>
                            <td class="k">{{ __('receipt.payment_method_label') }}</td>
                            <td>{{ $paymentMethod }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <table class="items">
            <thead>
                <tr>
                    <th>{{ __('receipt.item') }}</th>
                    <th class="qty">{{ __('receipt.quantity') }}</th>
                    <th class="num money">{{ __('receipt.price') }}</th>
                    <th class="num money">{{ __('receipt.amount') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($lines as $line)
                    <tr>
                        <td>
                            {{ $line['item'] }}
                            @if ($line['detail'] !== '')
                                <div class="detail">{{ $line['detail'] }}</div>
                            @endif
                        </td>
                        <td class="qty">{{ $line['quantity'] }}</td>
                        <td class="num">{{ $line['price'] }}</td>
                        <td class="num">{{ $line['amount'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table class="totals">
            <tr>
                <td>{{ __('receipt.subtotal') }}</td>
                <td class="num">{{ $subtotal }}</td>
            </tr>
            <tr class="grand">
                <td>{{ __('receipt.total') }}</td>
                <td class="num">{{ $total }}</td>
            </tr>
        </table>

        <p class="note">{{ __('receipt.currency_note') }}</p>
    </div>

    <div class="footer">
        <strong>{{ __('receipt.thank_you') }}</strong><br>
        @if ($contactEmail)
            {{ __('receipt.contact_email', ['email' => $contactEmail]) }}<br>
        @else
            {{ __('receipt.contact_portal', ['url' => $portalUrl]) }}<br>
        @endif
        {{ __('receipt.computer_generated') }}
    </div>
</body>
</html>
