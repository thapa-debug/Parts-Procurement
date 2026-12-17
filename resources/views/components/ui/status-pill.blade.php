@props(['status', 'audience' => 'admin', 'urlSourced' => false, 'locale' => null])

{{--
    Status pill (heiwa-design-system.md §2). Label and colours come only
    from config/statuses.php, for the given audience (admin | buyer |
    vendor): each party sees its own label, never another's. Renders
    nothing when that audience has no label for the status.
    Colours: the entry's bg/fg/dot, unless it has an audience_colors
    override for this audience.
    url-sourced: admin only, the "Purchased from URL" override
    (admin_url_label: a URL-sourced request has no vendor).
    status: a RequestStatus or its DB string.
--}}
@php
    $value = $status instanceof \App\Enums\RequestStatus ? $status->value : (string) $status;

    $config = config("statuses.{$value}")
        ?? throw new InvalidArgumentException("No config/statuses.php entry for status [{$value}].");

    if (! in_array($audience, ['admin', 'buyer', 'vendor'], true)) {
        throw new InvalidArgumentException("Unknown x-ui.status-pill audience [{$audience}].");
    }

    $labelKey = $audience === 'admin' && $urlSourced && isset($config['admin_url_label'])
        ? $config['admin_url_label']
        : $config["{$audience}_label"];

    $colors = $config['audience_colors'][$audience] ?? $config;
@endphp

@if ($labelKey)
    <span
        {{ $attributes->class('inline-flex items-center gap-1.5 rounded-full py-[3px] pr-2.5 pl-2 text-xs font-semibold whitespace-nowrap') }}
        style="background: {{ $colors['bg'] }}; color: {{ $colors['fg'] }}"
    >
        <span class="size-1.5 shrink-0 rounded-full" style="background: {{ $colors['dot'] }}" aria-hidden="true"></span>{{ __($labelKey, [], $locale) }}
    </span>
@endif
