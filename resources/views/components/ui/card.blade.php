{{-- Card (heiwa-design-system.md §1.4): white surface, 1px line border, 10px radius, 24px padding. --}}
<div {{ $attributes->class('bg-surface border border-line rounded-card p-6') }}>
    {{ $slot }}
</div>
