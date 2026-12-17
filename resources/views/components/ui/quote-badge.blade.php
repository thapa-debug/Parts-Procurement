@props(['state'])

{{--
    Per-quote badge (heiwa-design-system.md §2.1), inside a request's quote
    list. The default label is the admin wording; the buyer page passes its
    own label in the slot (same state colours, buyer-facing words). state: free | presented | buyer_selected |
    paid | free_confirmed | order_confirmed. free_confirmed (a confirmed
    無償 order) has no §2.1 colour of its own: it takes Paid's, since it is
    the same "payment gate open" moment, and its label tells them apart.
    data-quote-badge is a stable hook for tests, independent of colour.
--}}
@php
    $colours = match ($state) {
        'free' => 'bg-[#f1f3f6] text-[#4b5563]',
        'presented' => 'bg-[#efebfc] text-[#5332a8]',
        'buyer_selected' => 'bg-[#e9effa] text-[#1f4389]',
        'paid', 'free_confirmed' => 'bg-[#e2f4e8] text-[#17603a]',
        'order_confirmed' => 'bg-[#2954a6] text-[#ffffff]',
        default => throw new InvalidArgumentException("Unknown x-ui.quote-badge state [{$state}]."),
    };
@endphp

<span data-quote-badge="{{ $state }}" {{ $attributes->class("inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-[3px] text-xs font-semibold {$colours}") }}>
    {{ $slot->isEmpty() ? __("admin.request_detail.{$state}_badge") : $slot }}
</span>
