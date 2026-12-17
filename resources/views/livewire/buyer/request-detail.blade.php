<div class="max-w-5xl">
    @php
        // Option numbers are display order (1-based), shared by the card
        // tags and the sticky bar's selection summary.
        $selectedNumber = null;
        $selectedOption = null;
        foreach ($options as $index => $option) {
            if ($option['is_selected']) {
                $selectedNumber = $index + 1;
                $selectedOption = $option;
            }
        }

        $canCheckout = $partRequest->status === \App\Enums\RequestStatus::Quoted && ($hasSingleQuote || $selectedOption !== null);
        $showCheckoutBar = $canCheckout || $canResumePayment;
    @endphp

    {{-- Header: part name, buyer status pill, then the vehicle/VIN/code meta line. --}}
    <a href="{{ route('buyer.requests.index') }}" class="inline-flex items-center gap-1 text-[13px] font-medium text-ink-muted hover:text-ink">
        &larr; {{ __('buyer.request_detail.back_link') }}
    </a>

    <div class="mt-2 flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-[650] tracking-[-0.02em] text-ink">{{ $partRequest->part_name }}</h1>
        <x-ui.status-pill :status="$partRequest->status" audience="buyer" />
    </div>
    <p class="mt-1 flex flex-wrap items-center gap-x-2 text-sm text-ink-muted">
        <span>{{ $partRequest->maker->name }} {{ $partRequest->car_model }}</span>
        <span aria-hidden="true">·</span>
        <span class="font-mono text-[13px]">{{ $partRequest->vin }}</span>
        <span aria-hidden="true">·</span>
        <span class="font-mono text-[13px]">{{ $partRequest->request_code }}</span>
    </p>

    {{-- Payment state: at most one of confirming / complete payment / awaiting. --}}
    @if ($paymentConfirming)
        {{-- Stripe says the payment is in flight (e.g. right after the
        buyer paid): never "Complete payment". Re-asks Stripe every 10s
        (reconcile) and flips to "Payment confirmed" by itself. --}}
        <div class="mt-6 rounded-card border border-brand/20 bg-brand-tint p-5" wire:poll.10s="refreshPaymentStatus">
            <h2 class="flex items-center gap-2 text-[15px] font-semibold text-brand-deep">
                <svg class="size-4 animate-spin text-brand" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                {{ __('buyer.request_detail.payment_confirming_heading') }}
            </h2>
            <p class="mt-1 text-sm text-ink-muted">{{ __('buyer.request_detail.payment_confirming_body') }}</p>
        </div>
    @elseif ($canResumePayment)
        {{-- Abandoned mid-payment: the way back to finish it. Links to the
        checkout page, whose resume form mounts the card form on the SAME
        PaymentIntent (ResumeStripePaymentAction) -- never a second charge. --}}
        <div class="mt-6 flex flex-wrap items-center justify-between gap-4 rounded-card border border-line border-t-4 border-t-action bg-surface p-5">
            <div class="max-w-xl">
                <h2 class="text-[15px] font-semibold text-ink">{{ __('buyer.request_detail.resume_payment_heading') }}</h2>
                <p class="mt-1 text-sm text-ink-muted">{{ __('buyer.request_detail.resume_payment_body') }}</p>
            </div>
            <x-ui.button :href="route('buyer.requests.checkout', $partRequest->id)" class="shrink-0">
                {{ __('buyer.request_detail.resume_payment_button') }}
                <span aria-hidden="true">&rarr;</span>
            </x-ui.button>
        </div>
    @elseif ($partRequest->status === \App\Enums\RequestStatus::AwaitingPayment)
        {{-- Awaiting payment but nothing left to resume from here (e.g. the
        payment is already going through): just say so. --}}
        <div class="mt-6 rounded-card border border-brand/20 bg-brand-tint p-5">
            <h2 class="text-[15px] font-semibold text-brand-deep">{{ __('buyer.request_detail.awaiting_payment_heading') }}</h2>
            <p class="mt-1 text-sm text-ink-muted">{{ __('buyer.request_detail.awaiting_payment_body') }}</p>
        </div>
    @endif

    {{-- shipping_method is set by SelectQuoteAction, the moment the buyer
    picks a quote -- present as soon as one's been chosen, free or paid
    alike, so this guard is really just hasBeenPaid() with a defensive
    null-check against a request paid for before that column existed. --}}
    @if ($partRequest->hasBeenPaid() && $partRequest->shipping_method)
        <x-paid-status-banner :heading="$statusBanner['heading']" :body="$statusBanner['body']" />

        <x-ui.card class="mt-6 border-t-4 border-t-success">
            <h2 class="text-[15px] font-semibold text-ink">
                {{ $partRequest->is_free ? __('buyer.request_detail.payment_summary_section_free') : __('buyer.request_detail.payment_summary_section') }}
            </h2>

            <dl class="mt-4 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-[13px] text-ink-muted">{{ __('buyer.request_detail.payment_summary_part_price') }}</dt>
                    <dd class="mt-0.5 font-mono font-medium text-ink">¥{{ number_format($partRequest->buyer_price) }}</dd>
                </div>

                <div>
                    <dt class="text-[13px] text-ink-muted">{{ __('buyer.request_detail.payment_summary_shipping_fee') }}</dt>
                    <dd class="mt-0.5 font-mono font-medium text-ink">¥{{ number_format($partRequest->shipping_fee) }}</dd>
                </div>

                <div>
                    <dt class="text-[13px] text-ink-muted">{{ __('buyer.request_detail.payment_summary_shipping_method') }}</dt>
                    <dd class="mt-0.5 font-medium text-ink">{{ __('enums.shipping_method.'.$partRequest->shipping_method->value) }}</dd>
                </div>

                <div>
                    <dt class="text-[13px] text-ink-muted">
                        {{ $partRequest->is_free ? __('buyer.request_detail.payment_summary_total_free') : __('buyer.request_detail.payment_summary_total') }}
                    </dt>
                    <dd class="mt-0.5 font-mono text-lg font-bold text-ink">¥{{ number_format($partRequest->buyer_price + $partRequest->shipping_fee) }}</dd>
                </div>

                <div class="sm:col-span-2">
                    <dt class="text-[13px] text-ink-muted">{{ __('buyer.request_detail.payment_summary_shipping_to') }}</dt>
                    <dd class="mt-0.5 font-medium text-ink">
                        {{ $partRequest->shipping_recipient_name }} ({{ $partRequest->shipping_phone }})<br>
                        {{ $partRequest->shipping_postal_code }}, {{ $partRequest->shipping_country }}@if ($partRequest->shipping_state), {{ $partRequest->shipping_state }}@endif, {{ $partRequest->shipping_city }}<br>
                        {{ $partRequest->shipping_address_line1 }}
                        @if ($partRequest->shipping_address_line2)
                            <br>{{ $partRequest->shipping_address_line2 }}
                        @endif
                    </dd>
                </div>
            </dl>

            @if ($receiptAvailable)
                <div class="mt-5 border-t border-line-soft pt-4">
                    <x-ui.button variant="secondary" :href="route('buyer.requests.receipt', $partRequest->id)">
                        <x-slot:icon>
                            <svg viewBox="0 0 20 20" fill="currentColor"><path d="M10.75 2.75a.75.75 0 0 0-1.5 0v8.614L6.295 8.235a.75.75 0 1 0-1.09 1.03l4.25 4.5a.75.75 0 0 0 1.09 0l4.25-4.5a.75.75 0 0 0-1.09-1.03l-2.955 3.129V2.75Z" /><path d="M3.5 12.75a.75.75 0 0 0-1.5 0v2.5A2.75 2.75 0 0 0 4.75 18h10.5A2.75 2.75 0 0 0 18 15.25v-2.5a.75.75 0 0 0-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5Z" /></svg>
                        </x-slot:icon>
                        {{ __('buyer.request_detail.download_receipt') }}
                    </x-ui.button>
                </div>
            @endif
        </x-ui.card>
    @endif

    {{-- Leg 2, buyer side (fulfillment_shipment_spec.md §7): once shipped,
    Heiwa's carrier + tracking number and "Confirm receipt"; once received,
    the delivered state. Only the buyer's own shipment -- never the
    vendor's leg. --}}
    @if ($partRequest->shipped_to_buyer_at)
        @php $delivered = $partRequest->status === \App\Enums\RequestStatus::Received; @endphp
        <x-ui.card class="mt-6 border-t-4 {{ $delivered ? 'border-t-success' : 'border-t-[#1b8aa3]' }}">
            <h2 class="text-base font-semibold text-ink">
                {{ __($delivered ? 'buyer.request_detail.delivery_delivered_section' : 'buyer.request_detail.delivery_shipped_section') }}
            </h2>
            <p class="mt-1 text-sm text-ink-muted">
                {{ __($delivered ? 'buyer.request_detail.delivery_delivered_help' : 'buyer.request_detail.delivery_shipped_help') }}
            </p>

            <dl class="mt-4 grid grid-cols-1 gap-4 text-sm sm:grid-cols-4">
                <div>
                    <dt class="text-ink-muted">{{ __('buyer.request_detail.delivery_carrier_label') }}</dt>
                    <dd class="mt-0.5 font-medium text-ink">{{ \App\Support\Carrier::label($partRequest->buyer_carrier) }}</dd>
                </div>
                <div>
                    <dt class="text-ink-muted">{{ __('buyer.request_detail.delivery_tracking_label') }}</dt>
                    <dd class="mt-0.5 font-mono font-medium break-all text-ink">{{ $partRequest->buyer_tracking }}</dd>
                </div>
                <div>
                    <dt class="text-ink-muted">{{ __('buyer.request_detail.delivery_shipped_at_label') }}</dt>
                    <dd class="mt-0.5 font-medium text-ink">{{ $partRequest->shipped_to_buyer_at->format('Y-m-d') }}</dd>
                </div>
                @if ($partRequest->delivered_at)
                    <div>
                        <dt class="text-ink-muted">{{ __('buyer.request_detail.delivery_delivered_at_label') }}</dt>
                        <dd class="mt-0.5 font-medium text-ink">{{ $partRequest->delivered_at->format('Y-m-d') }}</dd>
                    </div>
                @endif
            </dl>

            @if ($partRequest->status === \App\Enums\RequestStatus::Shipped)
                <div class="mt-5">
                    <x-ui.button
                        size="lg"
                        wire:click="confirmDelivery"
                        wire:confirm="{{ __('buyer.request_detail.delivery_confirm_dialog') }}"
                        busy-target="confirmDelivery"
                        :busy-label="__('buyer.request_detail.delivery_confirm_busy')"
                    >
                        {{ __('buyer.request_detail.delivery_confirm_button') }}
                    </x-ui.button>
                </div>
            @endif
        </x-ui.card>
    @endif

    {{-- Quotes: one fixed price, a grid of options, or the empty state.
    Nothing here ever says how the part was sourced. --}}
    <section class="mt-8">
        <h2 class="text-base font-semibold text-ink">{{ __('buyer.request_detail.quote_section') }}</h2>

        @error('selectQuote')
            <p class="mt-2 text-sm text-danger" role="alert">{{ $message }}</p>
        @enderror

        @if (count($options) > 0 || $hasSingleQuote)
            <p class="mt-1 max-w-2xl text-sm text-ink-muted">
                @if ($partRequest->status === \App\Enums\RequestStatus::AwaitingPayment)
                    {{ __('buyer.request_detail.quote_awaiting_payment_help') }}
                @elseif ($partRequest->hasBeenPaid())
                    {{ $partRequest->is_free ? __('buyer.request_detail.quote_locked_help_free') : __('buyer.request_detail.quote_locked_help') }}
                @elseif ($hasSingleQuote)
                    {{ __('buyer.request_detail.quote_single_help') }}
                @else
                    {{ __('buyer.request_detail.quote_options_help') }}
                @endif
            </p>

            @if ($hasSingleQuote)
                {{-- One fixed quote, nothing to choose between: just the
                marked-up price (the only price a buyer ever sees). --}}
                <div @class([
                    'mt-4 max-w-sm rounded-card border-2 bg-surface p-5 shadow-[0_8px_20px_rgba(17,24,39,0.06)]',
                    'border-success' => $paymentConfirmed,
                    'border-brand' => ! $paymentConfirmed,
                ])>
                    <p class="text-[13px] text-ink-muted">{{ __('buyer.request_detail.quote_price_label') }}</p>
                    <p class="mt-0.5 font-mono text-2xl font-bold text-ink">¥{{ number_format($partRequest->buyer_price) }}</p>

                    @if ($paymentConfirmed)
                        <div class="mt-3">
                            <x-ui.quote-badge :state="$partRequest->is_free ? 'free_confirmed' : 'paid'">
                                {{ $partRequest->is_free ? __('buyer.request_detail.quote_free_confirmed_badge') : __('buyer.request_detail.quote_paid_badge') }}
                            </x-ui.quote-badge>
                        </div>
                    @endif
                </div>
            @endif

            @if (count($options) > 0)
                <div class="mt-4 grid gap-4 [grid-template-columns:repeat(auto-fit,minmax(min(100%,420px),1fr))]">
                    @foreach ($options as $option)
                        <article @class([
                            'flex flex-col rounded-card bg-surface p-4',
                            'border-2 border-success shadow-[0_8px_20px_rgba(17,24,39,0.06)]' => $option['is_selected'] && $paymentConfirmed,
                            'border-2 border-brand shadow-[0_8px_20px_rgba(17,24,39,0.06)]' => $option['is_selected'] && ! $paymentConfirmed,
                            'border border-line' => ! $option['is_selected'],
                        ])>
                            <div class="relative">
                                <x-photo-gallery :photos="$option['photos']" />
                                <span class="pointer-events-none absolute top-2 left-2 rounded-full bg-ink/75 px-2.5 py-0.5 text-xs font-semibold text-white">
                                    {{ __('buyer.request_detail.quote_option_tag', ['number' => $loop->iteration]) }}
                                </span>
                            </div>

                            <div class="mt-4 flex items-center gap-2.5">
                                <x-ui.rank-chip :rank="$option['quality_rank']" />
                                <span class="text-sm font-semibold text-ink">
                                    {{ __('buyer.request_detail.quote_grade', ['rank' => strtoupper($option['quality_rank']->value), 'name' => __('ui.rank.'.$option['quality_rank']->value)]) }}
                                </span>
                            </div>

                            @if ($option['lead_time'] || $option['weight_kg'] !== null)
                                <dl class="mt-3 flex flex-wrap gap-x-6 gap-y-1 text-[13px]">
                                    @if ($option['lead_time'])
                                        <div class="flex gap-1.5">
                                            <dt class="text-ink-muted">{{ __('buyer.request_detail.quote_ready_to_ship') }}</dt>
                                            <dd class="font-medium text-ink">{{ __('enums.lead_time.'.$option['lead_time']->value) }}</dd>
                                        </div>
                                    @endif
                                    @if ($option['weight_kg'] !== null)
                                        <div class="flex gap-1.5">
                                            <dt class="text-ink-muted">{{ __('buyer.request_detail.quote_weight') }}</dt>
                                            {{-- Not font-mono: a monospace space is a full
                                            character wide, so "6 kg" read as "6  kg". --}}
                                            <dd class="font-medium text-ink">{{ __('buyer.request_detail.quote_weight_value', ['kg' => rtrim(rtrim($option['weight_kg'], '0'), '.')]) }}</dd>
                                        </div>
                                    @endif
                                </dl>
                            @endif

                            <div class="mt-auto flex flex-wrap items-end justify-between gap-3 pt-4">
                                <p class="font-mono text-2xl font-bold text-ink">¥{{ number_format($option['buyer_price']) }}</p>

                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($option['is_free'])
                                        <x-ui.quote-badge state="free">{{ __('buyer.request_detail.quote_free_badge') }}</x-ui.quote-badge>
                                    @endif

                                    @if ($option['is_selected'] && $paymentConfirmed)
                                        <x-ui.quote-badge :state="$option['is_free'] ? 'free_confirmed' : 'paid'">
                                            {{ $option['is_free'] ? __('buyer.request_detail.quote_free_confirmed_badge') : __('buyer.request_detail.quote_paid_badge') }}
                                        </x-ui.quote-badge>
                                    @elseif ($option['is_selected'])
                                        <x-ui.quote-badge state="buyer_selected">{{ __('buyer.request_detail.quote_selected_badge') }}</x-ui.quote-badge>
                                    @elseif (! $partRequest->quoteChoiceLocked())
                                        <x-ui.button
                                            variant="secondary"
                                            wire:click="selectQuote({{ $option['presented_quote_id'] }})"
                                            wire:confirm="{{ __('buyer.request_detail.select_quote_confirm', ['price' => number_format($option['buyer_price'])]) }}"
                                            busy-target="selectQuote({{ $option['presented_quote_id'] }})"
                                        >
                                            {{ __('buyer.request_detail.select_quote_button') }}
                                        </x-ui.button>
                                    @endif
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif

            @if ($showShippingNote)
                <p class="mt-4 max-w-md text-xs text-ink-faint">{{ __('buyer.request_detail.quote_price_excludes_shipping') }}</p>
            @endif
        @else
            {{-- Empty state (§3.9). --}}
            <div class="mt-4 flex flex-col items-center rounded-card border border-dashed border-line-input bg-surface px-6 py-10 text-center">
                <span class="flex size-11 items-center justify-center rounded-field bg-brand-tint text-brand" aria-hidden="true">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-3.5-3.5"/></svg>
                </span>
                <p class="mt-3 text-[15px] font-semibold text-ink">{{ __('buyer.request_detail.awaiting_quote_heading') }}</p>
                <p class="mt-1 max-w-md text-sm text-ink-muted">{{ __('buyer.request_detail.awaiting_quote') }}</p>
            </div>
        @endif
    </section>

    <x-ui.card class="mt-8">
        <h2 class="text-[15px] font-semibold text-ink">{{ __('buyer.request_detail.details_section') }}</h2>

        <dl class="mt-4 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-[13px] text-ink-muted">{{ __('buyer.request_detail.part_type_label') }}</dt>
                <dd class="mt-0.5 font-medium text-ink">{{ __('buyer.request_detail.part_type.'.$partRequest->part_type->value) }}</dd>
            </div>

            <div>
                <dt class="text-[13px] text-ink-muted">{{ __('buyer.request_detail.maker_label') }}</dt>
                <dd class="mt-0.5 font-medium text-ink">{{ $partRequest->maker->name }}</dd>
            </div>

            <div>
                <dt class="text-[13px] text-ink-muted">{{ __('buyer.request_detail.car_model_label') }}</dt>
                <dd class="mt-0.5 font-medium text-ink">{{ $partRequest->car_model }}</dd>
            </div>

            <div>
                <dt class="text-[13px] text-ink-muted">{{ __('buyer.request_detail.vin_label') }}</dt>
                <dd class="mt-0.5 font-mono font-medium text-ink">{{ $partRequest->vin }}</dd>
            </div>

            <div>
                <dt class="text-[13px] text-ink-muted">{{ __('buyer.request_detail.oem_part_number_label') }}</dt>
                <dd class="mt-0.5 font-mono font-medium text-ink">{{ $partRequest->oem_part_number ?? __('buyer.request_detail.not_provided') }}</dd>
            </div>

            <div>
                <dt class="text-[13px] text-ink-muted">{{ __('buyer.request_detail.requested_at_label') }}</dt>
                <dd class="mt-0.5 font-medium text-ink">{{ $partRequest->created_at->format('Y-m-d H:i') }}</dd>
            </div>

            <div class="sm:col-span-2">
                <dt class="text-[13px] text-ink-muted">{{ __('buyer.request_detail.part_name_label') }}</dt>
                <dd class="mt-0.5 font-medium text-ink">{{ $partRequest->part_name }}</dd>
            </div>

            <div class="sm:col-span-2">
                <dt class="text-[13px] text-ink-muted">{{ __('buyer.request_detail.reference_url_label') }}</dt>
                <dd class="mt-0.5 font-medium text-ink">
                    @if ($partRequest->reference_url)
                        <a href="{{ $partRequest->reference_url }}" target="_blank" rel="noopener noreferrer" class="break-all text-brand hover:underline">
                            {{ $partRequest->reference_url }}
                        </a>
                    @else
                        {{ __('buyer.request_detail.not_provided') }}
                    @endif
                </dd>
            </div>

            <div class="sm:col-span-2">
                <dt class="text-[13px] text-ink-muted">{{ __('buyer.request_detail.memo_label') }}</dt>
                <dd class="mt-0.5 whitespace-pre-line font-medium text-ink">{{ $partRequest->memo ?? __('buyer.request_detail.not_provided') }}</dd>
            </div>
        </dl>
    </x-ui.card>

    {{-- Sticky checkout bar: the current selection + the existing way
    forward (checkout, or finishing an abandoned payment). Same routes as
    before -- only where they sit has changed. --}}
    @if ($showCheckoutBar)
        <div class="sticky bottom-4 z-20 mt-8 flex flex-wrap items-center justify-between gap-4 rounded-card border border-line bg-surface px-5 py-3.5 shadow-[0_8px_20px_rgba(17,24,39,0.08)]">
            <div class="min-w-0">
                <p class="text-xs font-semibold text-ink-muted">{{ __('buyer.request_detail.selection_label') }}</p>
                <p class="mt-0.5 flex flex-wrap items-baseline gap-x-3 text-sm text-ink">
                    @if ($selectedOption !== null)
                        <span class="font-semibold">{{ __('buyer.request_detail.selection_option', ['number' => $selectedNumber, 'rank' => strtoupper($selectedOption['quality_rank']->value)]) }}</span>
                        <span class="font-mono text-base font-bold">¥{{ number_format($selectedOption['buyer_price']) }}</span>
                    @else
                        <span class="font-semibold">{{ __('buyer.request_detail.selection_single') }}</span>
                        <span class="font-mono text-base font-bold">¥{{ number_format($partRequest->buyer_price) }}</span>
                    @endif
                </p>
            </div>

            @if ($canCheckout)
                <x-ui.button :href="route('buyer.requests.checkout', $partRequest->id)" size="lg">
                    {{ $partRequest->is_free ? __('buyer.request_detail.checkout_button_free') : __('buyer.request_detail.checkout_button') }}
                    <span aria-hidden="true">&rarr;</span>
                </x-ui.button>
            @else
                {{-- Where "Proceed to checkout" was: the same way back to
                finish the payment as the box at the top. --}}
                <x-ui.button :href="route('buyer.requests.checkout', $partRequest->id)" size="lg">
                    {{ __('buyer.request_detail.resume_payment_button') }}
                    <span aria-hidden="true">&rarr;</span>
                </x-ui.button>
            @endif
        </div>
    @endif
</div>
