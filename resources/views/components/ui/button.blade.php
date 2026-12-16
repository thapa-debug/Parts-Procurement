@props(['variant' => 'primary', 'href' => null, 'type' => 'button'])

{{--
    Button (heiwa-design-system.md §3.3). variant: primary | secondary.
    With href it renders a link styled as a button. Optional 16px leading
    icon via <x-slot:icon>. The money (pay/confirm) button is a separate,
    later component: it has its own lock + spinner rule.
--}}
@php
    $variantClasses = match ($variant) {
        'primary' => 'bg-brand text-white font-semibold hover:bg-brand-deep',
        'secondary' => 'bg-white border border-line-input text-ink font-[550] hover:bg-canvas',
        default => throw new InvalidArgumentException("Unknown x-ui.button variant [{$variant}]."),
    };

    $classes = 'inline-flex h-10 items-center justify-center gap-2 px-4 rounded-field text-sm transition '
        .'focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 '
        .'disabled:cursor-not-allowed disabled:opacity-50 '.$variantClasses;
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        @isset($icon)<span class="inline-flex size-4 shrink-0" aria-hidden="true">{{ $icon }}</span>@endisset
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>
        @isset($icon)<span class="inline-flex size-4 shrink-0" aria-hidden="true">{{ $icon }}</span>@endisset
        {{ $slot }}
    </button>
@endif
