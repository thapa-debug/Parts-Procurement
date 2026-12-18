@props(['label', 'name', 'id' => null, 'required' => false, 'help' => null, 'rows' => 3])

{{--
    Multi-line form field -- <x-ui.field>'s twin (heiwa-design-system.md
    §3.4): 13px semibold label, the same input border, 2px brand border plus
    soft 3px brand ring on focus, and the same danger error state. Extra
    attributes (wire:model, placeholder, ...) go on the <textarea>. help:
    optional muted hint. Errors come from the validation bag under the
    field's name.
--}}
@php
    $id ??= $name;
    // The web middleware shares $errors; outside a web request it may be unset.
    $errors ??= new \Illuminate\Support\ViewErrorBag;
    $hasError = $errors->has($name);
@endphp

<div class="flex flex-col gap-1.5">
    <label for="{{ $id }}" class="text-[13px] font-semibold text-ink">
        {{ $label }}@if ($required) <x-required-mark />@endif
    </label>

    <textarea
        id="{{ $id }}"
        name="{{ $name }}"
        rows="{{ $rows }}"
        @if ($required) required @endif
        @if ($hasError) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
        {{ $attributes->class([
            'rounded-field border bg-surface px-3.5 py-2.5 text-base font-normal text-ink outline-none',
            'focus:border-2 focus:border-brand focus:shadow-[0_0_0_3px_rgba(41,84,166,0.14)]',
            'border-line-input' => ! $hasError,
            'border-danger' => $hasError,
        ]) }}
    >{{ $slot }}</textarea>

    @if ($help)
        <p id="{{ $id }}-help" class="text-xs text-ink-muted">{{ $help }}</p>
    @endif

    @error($name)
        <p id="{{ $id }}-error" class="text-[13px] text-danger">{{ $message }}</p>
    @enderror
</div>
