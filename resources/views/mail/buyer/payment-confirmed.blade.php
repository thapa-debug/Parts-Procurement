{{--
    Buyer payment-confirmed email body (PaymentConfirmedNotification).
    Rendered with MailMessage::markdown(), so it gets the same branded
    layout/theme as every other email (resources/views/vendor/mail/*).

    Two shapes, chosen by the notification's is_free branch:
    - paid: a summary table (part price, shipping, total paid);
    - free: no amounts at all -- just $confirmationLine, never a ¥0 table.

    Isolation (CLAUDE.md §4): this view only prints the strings it is handed.
    The notification builds them from the buyer's own figures (snapshotted
    buyer_price/shipping_fee, the payment amount) -- never cost, margin or
    vendor. Keep it that way: don't pass a model in here.

    Expects: $greeting, $actionText, $actionUrl, $displayableActionUrl (from
    MailMessage), plus $intro, $status, $rows (list of [label, amount]
    strings, empty for a free order), $total ([label, amount] or null),
    $confirmationLine (string or null) and $receiptUrl (the PDF receipt's
    download link, or null -- a free order has no receipt).

    Lines stay flush-left on purpose: this is markdown, where indentation
    turns text into a code block.
--}}
@php
    // Escape the markdown table separator inside a cell.
    $cell = fn (string $value): string => str_replace('|', '\|', $value);
@endphp
<x-mail::message>
# {{ $greeting }}

{{ $intro }}

<x-mail::panel>
**{{ $status }}**
</x-mail::panel>

@if ($rows !== [])
<x-mail::table>
| {{ __('notifications.payment_table.item') }} | {{ __('notifications.payment_table.amount') }} |
| :--- | ---: |
@foreach ($rows as [$label, $amount])
| {{ $cell($label) }} | {{ $cell($amount) }} |
@endforeach
@if ($total !== null)
| **{{ $cell($total[0]) }}** | **{{ $cell($total[1]) }}** |
@endif
</x-mail::table>

@endif
@if ($receiptUrl !== null)
[{{ __('notifications.mail.payment_confirmed.receipt_link') }}]({{ $receiptUrl }})

@endif
@if ($confirmationLine !== null)
{{ $confirmationLine }}

@endif
<x-mail::button :url="$actionUrl">
{{ $actionText }}
</x-mail::button>

{{ __('notifications.mail.no_reply_notice') }}

@lang('Regards,')<br>
{{ __('app.name') }}

<x-slot:subcopy>
@lang(
    "If you're having trouble clicking the \":actionText\" button, copy and paste the URL below\n".
    'into your web browser:',
    [
        'actionText' => $actionText,
    ]
) <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
</x-mail::message>
