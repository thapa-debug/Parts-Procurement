@props(['href', 'active' => false])

{{--
    Active state (UX brush-up): the caller decides "active" via
    request()->routeIs(...) -- kept out of this component since the right
    route pattern differs per link (a wildcard for an index/show pair, an
    exact match for a single page). Single place defining what "active"
    LOOKS like, reused by every portal's header nav.
--}}
<a
    href="{{ $href }}"
    @if ($active) aria-current="page" @endif
    {{ $attributes->class([
        'rounded-field px-3 py-2 text-sm transition duration-150',
        'bg-[#f1f4f9] font-semibold text-ink' => $active,
        'font-medium text-ink-muted hover:bg-canvas hover:text-ink' => ! $active,
    ]) }}
>
    {{ $slot }}
</a>
