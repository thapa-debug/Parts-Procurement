@props(['name', 'thumbnail' => null, 'rank' => null])

{{--
    The part at the top of the checkout order summary: thumbnail, part
    name, grade. Takes plain values only (a photo URL string, a
    QualityRank) -- never a model -- so nothing here can reach the supplier
    or its cost. A reference-URL request has no photo or grade.
--}}
<div {{ $attributes->class('flex items-center gap-3') }}>
    <div class="size-16 shrink-0 overflow-hidden rounded-field border border-line bg-canvas">
        @if ($thumbnail)
            <img src="{{ $thumbnail }}" alt="" class="size-full object-cover">
        @else
            <span class="flex size-full items-center justify-center text-ink-faint" aria-hidden="true">
                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3 16.5h18M4.5 19.5h15a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5h-15A1.5 1.5 0 003 6v12a1.5 1.5 0 001.5 1.5z" /></svg>
            </span>
        @endif
    </div>
    <div class="min-w-0">
        <p class="truncate text-sm font-semibold text-ink">{{ $name }}</p>
        @if ($rank)
            <div class="mt-1 flex items-center gap-2">
                <x-ui.rank-chip :rank="$rank" class="[&>span:first-child]:size-6 [&>span:first-child]:text-xs" />
                <span class="text-xs text-ink-muted">{{ __('buyer.request_detail.quote_grade', ['rank' => strtoupper($rank->value), 'name' => __('ui.rank.'.$rank->value)]) }}</span>
            </div>
        @endif
    </div>
</div>
