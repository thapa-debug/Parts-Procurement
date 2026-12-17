{{-- The request lifecycle (CLAUDE.md §5) as a horizontal stepper, current
stage highlighted. Display only -- it reads the real status and never sets
one. procurement_failed has no step of its own: it shows in red on
"Order confirmed", the step it failed at. $quotesToReview adds the
derived "Quotes to review" caption under Vendor inquiry (a label over the
real status, not a status). $urlSourced marks Vendor inquiry as skipped
rather than done: a reference-URL request is priced straight from its URL
(SetUrlPriceAction) and never goes to vendors -- its connectors are dashed
too, so the path visibly bypasses that step -- and its order step reads
"Purchased from URL" (MarkPurchasedFromUrlAction) instead of "Order
confirmed". It skips "In transit to us" the same way: there is no vendor
to ship to us (docs/prototype/fulfillment_shipment_spec.md §1).

Every status word here comes from config/statuses.php's admin labels
(statuses.admin.*), the vocabulary the board's pills use, so the two pages
can't drift. A step node shows the short form: the label up to " · "
("Paid · confirm order" reads "Paid"). --}}
@props(['status', 'quotesToReview' => false, 'urlSourced' => false])

@php
    // Short form of a config/statuses.php admin label (see above).
    $label = fn (string $key, string $field = 'admin_label') => \Illuminate\Support\Str::before(__(config("statuses.{$key}.{$field}")), ' · ');

    $steps = collect([
        \App\Enums\RequestStatus::New,
        \App\Enums\RequestStatus::VendorInquiry,
        \App\Enums\RequestStatus::Quoted,
        \App\Enums\RequestStatus::AwaitingPayment,
        \App\Enums\RequestStatus::Paid,
        \App\Enums\RequestStatus::OrderedToVendor,
        \App\Enums\RequestStatus::InTransitToUs,
        \App\Enums\RequestStatus::AtWarehouse,
        \App\Enums\RequestStatus::Shipped,
        \App\Enums\RequestStatus::Received,
    ])->map(fn ($stepStatus) => [
        'status' => $stepStatus,
        // The order step of a URL-sourced request: "Purchased from URL".
        'label' => $urlSourced && $stepStatus === \App\Enums\RequestStatus::OrderedToVendor
            ? $label($stepStatus->value, 'admin_url_label')
            : $label($stepStatus->value),
    ])->all();

    // The vendor-only steps a URL-sourced request bypasses.
    $urlSkippedSteps = [\App\Enums\RequestStatus::VendorInquiry, \App\Enums\RequestStatus::InTransitToUs];

    $failed = $status === \App\Enums\RequestStatus::ProcurementFailed;
    $currentStatus = $failed ? \App\Enums\RequestStatus::OrderedToVendor : $status;
    $currentIndex = collect($steps)->search(fn ($step) => $step['status'] === $currentStatus);
@endphp

<nav aria-label="{{ __('admin.request_detail.stepper.aria_label') }}" {{ $attributes->class('overflow-x-auto rounded-card border border-line bg-surface px-5 py-3.5') }}>
    <ol class="flex min-w-max items-center gap-2 text-xs">
        @foreach ($steps as $index => $step)
            @php
                $isSkipped = $urlSourced && in_array($step['status'], $urlSkippedSteps, true);
                $isDone = $index < $currentIndex && ! $isSkipped;
                $isCurrent = $index === $currentIndex;
                $isFailed = $isCurrent && $failed;
            @endphp

            @if ($index > 0)
                @php
                    // Either end of this connector is a skipped vendor step.
                    $touchesSkipped = $urlSourced && array_intersect(
                        array_map(fn ($s) => $s->value, $urlSkippedSteps),
                        [$steps[$index - 1]['status']->value, $step['status']->value],
                    ) !== [];
                @endphp
                <li aria-hidden="true" @class([
                    'w-6 shrink-0 sm:w-10',
                    'h-px' => ! $touchesSkipped,
                    'h-0 border-t border-dashed' => $touchesSkipped,
                    'bg-brand' => $index <= $currentIndex && ! $touchesSkipped,
                    'bg-line' => $index > $currentIndex && ! $touchesSkipped,
                    'border-brand' => $index <= $currentIndex && $touchesSkipped,
                    'border-line' => $index > $currentIndex && $touchesSkipped,
                ])></li>
            @endif

            <li class="flex shrink-0 items-center gap-1.5" @if ($isCurrent) aria-current="step" @endif>
                <span @class([
                    'flex size-5 shrink-0 items-center justify-center rounded-full text-[10px] font-semibold',
                    'bg-brand text-white' => $isDone,
                    'border-2 border-brand bg-surface text-brand-deep' => $isCurrent && ! $isFailed,
                    'bg-danger text-white' => $isFailed,
                    'border border-dashed border-line-input bg-surface text-ink-faint' => $isSkipped,
                    'bg-[#eef0f3] text-ink-faint' => ! $isDone && ! $isCurrent && ! $isSkipped,
                ])>
                    @if ($isSkipped)
                        <svg class="size-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M4 10a1 1 0 0 1 1-1h10a1 1 0 1 1 0 2H5a1 1 0 0 1-1-1Z" clip-rule="evenodd"/></svg>
                    @elseif ($isDone)
                        <svg class="size-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                    @elseif ($isFailed)
                        <svg class="size-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.3 5.3a1 1 0 0 0-1.4 1.4L8.6 10l-3.7 3.3a1 1 0 1 0 1.4 1.4L10 11.4l3.3 3.3a1 1 0 0 0 1.4-1.4L11.4 10l3.3-3.3a1 1 0 0 0-1.4-1.4L10 8.6 6.3 5.3Z"/></svg>
                    @else
                        {{ $index + 1 }}
                    @endif
                </span>
                <span class="flex flex-col leading-tight">
                    <span @class([
                        'whitespace-nowrap',
                        'font-semibold text-ink' => $isCurrent && ! $isFailed,
                        'font-semibold text-danger' => $isFailed,
                        'font-medium text-ink' => $isDone,
                        'text-ink-faint line-through' => $isSkipped,
                        'text-ink-muted' => ! $isDone && ! $isCurrent && ! $isSkipped,
                    ])>{{ $step['label'] }}</span>
                    @if ($isSkipped)
                        <span class="whitespace-nowrap text-[11px] text-brand-deep">{{ __('admin.request_detail.stepper.skipped_url_sourced') }}</span>
                    @elseif ($isFailed)
                        <span class="whitespace-nowrap text-[11px] text-danger">{{ $label(\App\Enums\RequestStatus::ProcurementFailed->value) }}</span>
                    @elseif ($isCurrent && $quotesToReview && $step['status'] === \App\Enums\RequestStatus::VendorInquiry)
                        <span class="whitespace-nowrap text-[11px] font-semibold text-[#9a3412]">{{ $label('quotes_to_review') }}</span>
                    @endif
                </span>
            </li>
        @endforeach
    </ol>
</nav>
