@props(['variant' => 'primary', 'href' => null, 'type' => 'button', 'size' => 'md', 'busyTarget' => null, 'busyLabel' => null])

{{--
    Button (heiwa-design-system.md §3.3). variant: primary | secondary |
    danger (the secondary look with danger-token text -- delete/deactivate).
    size: sm (h-8, compact inline row actions) | md (h-10) | lg (h-12, the
    money button). With href it renders a
    link styled as a button. Optional 16px leading icon via <x-slot:icon>.

    busy-target: the Livewire method this button runs. While that request
    is in flight the button is disabled and shows a spinner + busy-label
    ("Processing..." by default) instead of its text -- §3.3's rule for
    money / irreversible actions: lock, show progress, never double-submit.
--}}
@php
    $variantClasses = match ($variant) {
        'primary' => 'bg-brand text-white font-semibold hover:bg-brand-deep',
        'secondary' => 'bg-white border border-line-input text-ink font-[550] hover:bg-canvas',
        'danger' => 'bg-white border border-line-input text-danger font-[550] hover:border-danger/40 hover:bg-[#fdeceb]',
        default => throw new InvalidArgumentException("Unknown x-ui.button variant [{$variant}]."),
    };

    $sizeClasses = match ($size) {
        'sm' => 'h-8 px-3 text-[13px]',
        'md' => 'h-10 px-4 text-sm',
        'lg' => 'h-12 px-5 text-sm',
        default => throw new InvalidArgumentException("Unknown x-ui.button size [{$size}]."),
    };

    $classes = "inline-flex items-center justify-center gap-2 rounded-field transition {$sizeClasses} "
        .'focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 '
        .'disabled:cursor-not-allowed disabled:opacity-50 '.$variantClasses;

    if ($busyTarget) {
        $attributes = $attributes->merge(['wire:loading.attr' => 'disabled', 'wire:target' => $busyTarget]);
    }
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        @isset($icon)<span class="inline-flex size-4 shrink-0" aria-hidden="true">{{ $icon }}</span>@endisset
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>
        @if ($busyTarget)
            <span wire:loading.remove wire:target="{{ $busyTarget }}" class="inline-flex items-center gap-2">
                @isset($icon)<span class="inline-flex size-4 shrink-0" aria-hidden="true">{{ $icon }}</span>@endisset
                {{ $slot }}
            </span>
            <span wire:loading.inline-flex wire:target="{{ $busyTarget }}" class="items-center gap-2" role="status">
                <span class="size-4 shrink-0 animate-spin rounded-full border-2 border-current border-t-transparent" aria-hidden="true"></span>
                {{ $busyLabel ?? __('ui.button.processing') }}
            </span>
        @else
            @isset($icon)<span class="inline-flex size-4 shrink-0" aria-hidden="true">{{ $icon }}</span>@endisset
            {{ $slot }}
        @endif
    </button>
@endif
