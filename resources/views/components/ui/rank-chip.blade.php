@props(['rank', 'withLabel' => false, 'locale' => null])

{{--
    Quality rank chip (heiwa-design-system.md §2.2): 30px square, 6px
    radius, weight 700, the rank letter inside. with-label adds the rank's
    name beside it. rank: a QualityRank or its value (s/a/b/c, any case).
--}}
@php
    $value = $rank instanceof \App\Enums\QualityRank ? $rank->value : strtolower((string) $rank);

    [$bg, $fg] = match ($value) {
        's' => ['#1f4389', '#ffffff'],
        'a' => ['#e9effa', '#1f4389'],
        'b' => ['#fff3d6', '#8a4b00'],
        'c' => ['#f1f3f6', '#4b5563'],
        default => throw new InvalidArgumentException("Unknown quality rank [{$value}]."),
    };

    $label = __("ui.rank.{$value}", [], $locale);
@endphp

<span {{ $attributes->class('inline-flex items-center gap-2') }}>
    <span
        class="inline-flex size-[30px] shrink-0 items-center justify-center rounded-field text-[13px] font-bold"
        style="background: {{ $bg }}; color: {{ $fg }}"
        title="{{ $label }}"
    >{{ strtoupper($value) }}</span>
    @if ($withLabel)
        <span class="text-sm text-ink-muted">{{ $label }}</span>
    @else
        <span class="sr-only">{{ $label }}</span>
    @endif
</span>
