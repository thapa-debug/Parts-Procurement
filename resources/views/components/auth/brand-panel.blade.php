{{-- The brand half of the auth split screen (layouts/auth). Display only.
Shared by login and register so the two read as one set: same logo,
eyebrow, tagline, description and footer. Only the list differs, per the
designs -- $list="features" (login: why Heiwa) or "steps" (register: how
it works, numbered). Below lg the panel collapses to logo + eyebrow +
tagline + description; the list and footer are hidden. --}}
@props(['list' => 'features'])

@php
    $features = [
        ['key' => 'suppliers', 'icon' => '<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/><path d="m9 12 2 2 4-4"/>'],
        ['key' => 'graded', 'icon' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 17-5-5-9 8"/>'],
        ['key' => 'secure', 'icon' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>'],
    ];
    $steps = ['account', 'request', 'compare', 'pay'];
@endphp

<aside class="bg-auth-grid relative flex flex-col justify-between gap-10 overflow-hidden bg-brand-600 px-5 py-6 text-white sm:px-8 lg:min-h-screen lg:flex-1 lg:px-14 lg:py-12">
    <div class="flex items-center gap-3">
        <span class="flex size-10 items-center justify-center rounded-[10px] bg-white text-xl font-extrabold text-brand-600" aria-hidden="true">H</span>
        <span class="text-xl font-bold tracking-tight">{{ __('app.name') }}</span>
    </div>

    <div class="flex max-w-[520px] flex-col gap-5 lg:gap-[22px]">
        <span class="self-start rounded-full bg-white/12 px-2.5 py-1 text-xs font-semibold tracking-[0.08em] text-brand-100 uppercase">
            {{ __('auth.brand.eyebrow') }}
        </span>

        <p class="text-3xl leading-[1.1] font-bold tracking-[-0.025em] lg:text-[44px]">
            {{ __('auth.brand.tagline_line1') }}<br>{{ __('auth.brand.tagline_line2') }}
        </p>

        <p class="text-base leading-relaxed text-brand-100">{{ __('auth.brand.description') }}</p>

        @if ($list === 'steps')
            <ol class="mt-2 hidden flex-col lg:flex" aria-label="{{ __('auth.brand.steps_label') }}">
                @foreach ($steps as $step)
                    <li class="flex gap-3.5">
                        <span class="flex flex-col items-center">
                            <span class="flex size-[30px] flex-none items-center justify-center rounded-full bg-white text-[13px] font-bold text-brand-600">{{ $loop->iteration }}</span>
                            <span @class(['min-h-3.5 w-0.5 flex-1', 'bg-white/28' => ! $loop->last])></span>
                        </span>
                        <span class="flex flex-col gap-0.5 pt-1 pb-4">
                            <span class="font-semibold">{{ __('auth.brand.steps.'.$step.'.title') }}</span>
                            <span class="text-[13px] text-brand-200">{{ __('auth.brand.steps.'.$step.'.body') }}</span>
                        </span>
                    </li>
                @endforeach
            </ol>
        @else
            <ul class="mt-2 hidden flex-col gap-3.5 lg:flex">
                @foreach ($features as $feature)
                    <li class="flex items-start gap-3">
                        <span class="flex size-8 flex-none items-center justify-center rounded-lg bg-white/12">
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $feature['icon'] !!}</svg>
                        </span>
                        <span class="flex flex-col gap-0.5">
                            <span class="font-semibold">{{ __('auth.brand.features.'.$feature['key'].'.title') }}</span>
                            <span class="text-[13px] text-brand-200">{{ __('auth.brand.features.'.$feature['key'].'.body') }}</span>
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    <p class="hidden text-xs text-brand-200 lg:block">
        {{ __('auth.brand.copyright', ['year' => now()->year]) }}
    </p>
</aside>
