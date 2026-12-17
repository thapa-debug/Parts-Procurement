{{--
    Buyer order-shipped email body (OrderShippedNotification). Rendered with
    MailMessage::markdown(), so it gets the same branded layout/theme as
    every other email (resources/views/vendor/mail/*).

    Isolation (CLAUDE.md §4): this view only prints the strings it is handed
    -- the part name, the buyer's own shipping method and Heiwa's shipment
    to them. Never the vendor, the vendor's leg, cost or margin. Keep it
    that way: don't pass a model in here.

    Expects: $greeting, $actionText, $actionUrl, $displayableActionUrl (from
    MailMessage), plus $intro, $status, $rows (list of [label, value]
    strings), $trackingLabel, $tracking (shown in mono) and $note.

    Lines stay flush-left on purpose: this is markdown, where indentation
    turns text into a code block.
--}}
@php
    // Escape the markdown table separator inside a cell. The tracking
    // number goes in a backtick code span (raw HTML is escaped by Laravel's
    // mail markdown), so any backtick in it is dropped first.
    $cell = fn (string $value): string => str_replace('|', '\|', $value);
@endphp
<x-mail::message>
# {{ $greeting }}

{{ $intro }}

<x-mail::panel>
**{{ $status }}**
</x-mail::panel>

<x-mail::table>
| {{ __('notifications.shipment_table.item') }} | {{ __('notifications.shipment_table.detail') }} |
| :--- | :--- |
@foreach ($rows as [$label, $value])
| {{ $cell($label) }} | {{ $cell($value) }} |
@endforeach
| **{{ $cell($trackingLabel) }}** | `{{ $cell(str_replace('`', '', $tracking)) }}` |
</x-mail::table>

{{ $note }}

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
