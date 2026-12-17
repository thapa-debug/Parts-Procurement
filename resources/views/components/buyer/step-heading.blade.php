@props(['number'])

{{-- A numbered section heading (BuyerCheckout / BuyerRequest boards): brand number disc + title. --}}
<h2 {{ $attributes->class('flex items-center gap-2.5 text-[15px] font-semibold text-ink') }}>
    <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-brand text-xs font-bold text-white" aria-hidden="true">{{ $number }}</span>
    {{ $slot }}
</h2>
