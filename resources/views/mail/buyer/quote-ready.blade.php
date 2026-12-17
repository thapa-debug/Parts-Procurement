{{--
    Buyer quote email body, shared by QuotePresentedNotification (one row
    per presented option) and UrlQuotePricedNotification (one row). Rendered
    with MailMessage::markdown(), so it gets the same branded layout/theme as
    every other email (resources/views/vendor/mail/*).

    Isolation (CLAUDE.md §4): this view only prints the strings it is handed.
    The notifications build those from buyer-safe columns only (option
    number, grade, marked-up buyer_price) -- never cost, margin or vendor.
    Keep it that way: don't pass a model in here.

    Expects: $greeting, $actionText, $actionUrl, $displayableActionUrl (from
    MailMessage), plus $intro, $status, $columns, $alignments ('left' |
    'right' per column), $rows (list of cell-string lists), $notes and
    $closingLines (lists of strings).

    Lines stay flush-left on purpose: this is markdown, where indentation
    turns text into a code block.
--}}
@php
    // Escape the markdown table separator inside a cell (e.g. a part name).
    $cell = fn (string $value): string => str_replace('|', '\|', $value);
    $alignRow = collect($alignments)->map(fn (string $align): string => $align === 'right' ? '---:' : ':---')->implode(' | ');
@endphp
<x-mail::message>
# {{ $greeting }}

{{ $intro }}

<x-mail::panel>
**{{ $status }}**
</x-mail::panel>

<x-mail::table>
| {{ collect($columns)->map($cell)->implode(' | ') }} |
| {{ $alignRow }} |
@foreach ($rows as $row)
| {{ collect($row)->map($cell)->implode(' | ') }} |
@endforeach
</x-mail::table>

@foreach ($notes as $note)
{{ $note }}

@endforeach
<x-mail::button :url="$actionUrl">
{{ $actionText }}
</x-mail::button>

@foreach ($closingLines as $line)
{{ $line }}

@endforeach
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
