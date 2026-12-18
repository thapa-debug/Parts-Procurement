@props(['label', 'name', 'type' => 'text', 'id' => null, 'required' => false, 'help' => null, 'size' => 'md', 'labelHidden' => false])

{{--
    Form field (heiwa-design-system.md §3.4): 13px semibold label over a
    46px input; on focus a 2px brand border plus a soft 3px brand ring.
    type="password" adds a Show/Hide text toggle inside the bordered box.
    Extra attributes (wire:model, autocomplete, placeholder, ...) go on the
    <input>. help: optional muted hint under the input. Errors come from the validation bag under the field's name.
    size: md (the 46px form field) | sm (36px, for inline edit rows in a
    table). label-hidden: keeps the label for screen readers only, where
    the column header already names the field visually.
--}}
@php
    $id ??= $name;
    // The web middleware shares $errors; outside a web request it may be unset.
    $errors ??= new \Illuminate\Support\ViewErrorBag;
    $hasError = $errors->has($name);
    $focusRing = 'focus:border-2 focus:border-brand focus:shadow-[0_0_0_3px_rgba(41,84,166,0.14)]';
    $sizeClasses = match ($size) {
        'sm' => 'h-9 px-3 text-sm',
        'md' => 'h-[46px] px-3.5 text-base',
        default => throw new InvalidArgumentException("Unknown x-ui.field size [{$size}]."),
    };
@endphp

<div class="flex flex-col gap-1.5">
    <label for="{{ $id }}" @class(['text-[13px] font-semibold text-ink', 'sr-only' => $labelHidden])>
        {{ $label }}@if ($required) <x-required-mark />@endif
    </label>

    @if ($type === 'password')
        <div
            x-data="{ shown: false }"
            @class([
                'flex h-[46px] items-center rounded-field border bg-surface',
                'focus-within:border-2 focus-within:border-brand focus-within:shadow-[0_0_0_3px_rgba(41,84,166,0.14)]',
                'border-line-input' => ! $hasError,
                'border-danger' => $hasError,
            ])
        >
            <input
                id="{{ $id }}"
                name="{{ $name }}"
                type="password"
                x-bind:type="shown ? 'text' : 'password'"
                @if ($required) required @endif
                @if ($hasError) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
                {{ $attributes->class('h-full min-w-0 flex-1 rounded-field bg-transparent px-3.5 text-base font-normal text-ink outline-none') }}
            >
            <button
                type="button"
                x-on:click="shown = ! shown"
                x-bind:aria-pressed="shown.toString()"
                aria-controls="{{ $id }}"
                class="shrink-0 px-3.5 text-[13px] font-semibold text-brand hover:text-brand-deep focus:outline-none focus-visible:underline"
            >
                <span x-show="! shown">{{ __('ui.field.show_password') }}</span>
                <span x-show="shown" x-cloak>{{ __('ui.field.hide_password') }}</span>
            </button>
        </div>
    @else
        <input
            id="{{ $id }}"
            name="{{ $name }}"
            type="{{ $type }}"
            @if ($required) required @endif
            @if ($hasError) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
            {{ $attributes->class([
                $sizeClasses,
                'rounded-field border bg-surface font-normal text-ink outline-none',
                $focusRing,
                'border-line-input' => ! $hasError,
                'border-danger' => $hasError,
            ]) }}
        >
    @endif

    @if ($help)
        <p id="{{ $id }}-help" class="text-xs text-ink-muted">{{ $help }}</p>
    @endif

    @error($name)
        <p id="{{ $id }}-error" class="text-[13px] text-danger">{{ $message }}</p>
    @enderror
</div>
