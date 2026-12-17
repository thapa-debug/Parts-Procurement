<div class="max-w-6xl">
    {{-- Stripe.js MUST be loaded from Stripe's own CDN, never self-hosted/
    bundled (PCI SAQ-A requirement) -- only when it's actually the active
    gateway and there's a real charge to make (無償/free orders never load
    it, same as the stub gateway). Livewire full-page components need a
    single root element, so this stays inside the wrapping <div> rather
    than as a sibling of it. --}}
    @if ($isStripeGateway && ! $partRequest->is_free)
        <script src="https://js.stripe.com/v3/"></script>
    @endif

    @php
        $inputClass = 'mt-1.5 block h-10 w-full rounded-field border border-line-input bg-surface px-3 text-sm text-ink outline-none focus:border-brand focus:shadow-[0_0_0_3px_rgba(41,84,166,0.14)]';
        $sidebarClass = 'rounded-card border border-line bg-surface p-5 shadow-[0_8px_20px_rgba(17,24,39,0.06)] lg:sticky lg:top-6';
        $payButtonClass = 'inline-flex h-12 w-full items-center justify-center gap-2 rounded-field bg-brand px-5 text-sm font-semibold text-white transition hover:bg-brand-deep focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50';
        $spinner = '<svg class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>';
        $resumeTotal = $partRequest->buyer_price + $partRequest->shipping_fee;
    @endphp

    {{-- Header: logo + breadcrumb to "Checkout", and the secure-checkout label. --}}
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-4">
        <div class="flex min-w-0 flex-wrap items-center gap-2 text-sm">
            <span class="flex size-7 shrink-0 items-center justify-center rounded-field bg-brand text-sm font-bold text-white" aria-hidden="true">H</span>
            <a href="{{ route('buyer.requests.index') }}" class="text-ink-muted hover:text-ink">{{ __('buyer.checkout.breadcrumb_requests') }}</a>
            <span class="text-ink-faint" aria-hidden="true">/</span>
            <a href="{{ route('buyer.requests.show', $partRequest->id) }}" class="font-mono text-[13px] text-ink-muted hover:text-ink">{{ $partRequest->request_code }}</a>
            <span class="text-ink-faint" aria-hidden="true">/</span>
            <h1 class="font-semibold text-ink">{{ __('buyer.checkout.breadcrumb_checkout') }}</h1>
        </div>
        <span class="inline-flex items-center gap-1.5 text-[13px] font-medium text-ink-muted">
            <svg class="size-4 text-success" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z" clip-rule="evenodd"/></svg>
            {{ __('buyer.checkout.secure_checkout') }}
        </span>
    </div>

    @if ($canResumePayment)
        {{-- Abandoned checkout, resumed on the SAME PaymentIntent
        (Checkout::resumePayment / ResumeStripePaymentAction). Same Alpine
        component as the normal card step, in resume mode: it fetches the
        existing intent's client secret on load and mounts the card form
        against it -- never a new intent. The address is shown read-only:
        it was snapshotted when checkout started. --}}
        <form
            x-data="stripeCheckoutForm({
                publishableKey: @js($stripePublishableKey),
                resume: true,
            })"
            x-init="init()"
            @submit.prevent="cardMounted ? submit() : proceedToPayment()"
            class="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_360px]"
        >
            <div class="space-y-6">
                <div class="rounded-card border border-brand/20 bg-brand-tint p-4">
                    <p class="text-sm text-brand-deep">{{ __('buyer.checkout.resume_help') }}</p>
                </div>

                <x-ui.card>
                    <x-buyer.checkout-step number="1">{{ __('buyer.checkout.resume_shipping_to') }}</x-buyer.checkout-step>
                    <p class="mt-3 text-sm text-ink">
                        <span class="font-medium">{{ $partRequest->shipping_recipient_name }}</span><br>
                        <span class="text-ink-muted">
                            {{ $partRequest->shipping_postal_code }}, {{ $partRequest->shipping_country }}@if ($partRequest->shipping_state), {{ $partRequest->shipping_state }}@endif, {{ $partRequest->shipping_city }}, {{ $partRequest->shipping_address_line1 }}@if ($partRequest->shipping_address_line2), {{ $partRequest->shipping_address_line2 }}@endif
                        </span>
                    </p>

                    {{-- Why shipping can't be changed here, and the way out:
                    cancel this payment (Checkout::cancelPayment ->
                    CancelCheckoutAction, which refuses money already taken or
                    in flight) and check out again. --}}
                    <div class="mt-4 rounded-field border border-[#f3d48b] bg-[#fff3d6] p-4">
                        <p class="text-sm font-semibold text-[#8a4b00]">{{ __('buyer.checkout.resume_locked_heading') }}</p>
                        <p class="mt-1 text-sm text-[#8a4b00]">{{ __('buyer.checkout.resume_locked_body', ['total' => number_format($resumeTotal)]) }}</p>
                        <button
                            type="button"
                            wire:click="cancelPayment"
                            wire:confirm="{{ __('buyer.checkout.cancel_and_restart_confirm') }}"
                            wire:loading.attr="disabled"
                            wire:target="cancelPayment"
                            :disabled="processing"
                            class="mt-3 inline-flex h-10 items-center rounded-field border border-line-input bg-white px-4 text-sm font-[550] text-ink transition hover:bg-canvas disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {{ __('buyer.checkout.cancel_and_restart_button') }}
                        </button>
                    </div>
                </x-ui.card>

                <x-ui.card>
                    <div class="flex items-center justify-between gap-3">
                        <x-buyer.checkout-step number="2">{{ __('buyer.checkout.card_section') }}</x-buyer.checkout-step>
                        <span class="text-xs font-medium text-ink-faint">{{ __('buyer.checkout.powered_by_stripe') }}</span>
                    </div>
                    <p x-show="!cardMounted && !errorMessage" class="mt-3 text-sm text-ink-muted">{{ __('buyer.checkout.resume_loading') }}</p>
                    <div x-show="cardMounted">
                        <p class="mt-2 text-xs text-ink-muted">{{ __('buyer.checkout.card_section_help') }}</p>
                        <div x-ref="paymentElement" class="mt-4"></div>
                    </div>
                    <p x-show="errorMessage" x-cloak x-text="errorMessage" class="mt-2 text-sm text-danger" role="alert"></p>
                    <p class="mt-4 border-t border-line-soft pt-3 text-xs text-ink-faint">{{ __('buyer.checkout.card_security_note') }}</p>
                </x-ui.card>
            </div>

            <aside class="{{ $sidebarClass }}">
                <h2 class="text-[15px] font-semibold text-ink">{{ __('buyer.checkout.summary_section') }}</h2>
                <x-buyer.checkout-item class="mt-4" :name="$partRequest->part_name" :thumbnail="$partThumbnail" :rank="$partRank" />

                <dl class="mt-4 space-y-2 border-t border-line-soft pt-4 text-sm">
                    <div class="flex items-center justify-between">
                        <dt class="text-ink-muted">{{ __('buyer.checkout.summary_part_price') }}</dt>
                        <dd class="font-mono text-ink">¥{{ number_format($partRequest->buyer_price) }}</dd>
                    </div>
                    {{-- Read-only: the method and its fee were snapshotted
                    when checkout started, and the intent was created for
                    exactly this total. --}}
                    <div class="flex items-center justify-between">
                        <dt class="text-ink-muted">
                            {{ __('buyer.checkout.summary_shipping_fee') }}@if ($partRequest->shipping_method) · {{ __('enums.shipping_method.'.$partRequest->shipping_method->value) }}@endif
                        </dt>
                        <dd class="font-mono text-ink">¥{{ number_format($partRequest->shipping_fee) }}</dd>
                    </div>
                    <div class="flex items-center justify-between">
                        <dt class="text-ink-muted">{{ __('buyer.checkout.summary_inspection') }}</dt>
                        <dd class="text-ink">{{ __('buyer.checkout.summary_included') }}</dd>
                    </div>
                    <div class="flex items-center justify-between border-t border-line pt-3 text-base font-bold">
                        <dt class="text-ink">{{ __('buyer.checkout.summary_total') }}</dt>
                        <dd class="font-mono text-ink">¥{{ number_format($resumeTotal) }}</dd>
                    </div>
                </dl>

                <button
                    type="submit"
                    x-show="cardMounted"
                    :disabled="processing"
                    class="mt-5 {{ $payButtonClass }}"
                >
                    <span x-show="processing" x-cloak class="inline-flex">{!! $spinner !!}</span>
                    <span x-text="processing ? @js(__('buyer.checkout.processing_button')) : @js(__('buyer.checkout.pay_button_amount', ['amount' => number_format($resumeTotal)]))">{{ __('buyer.checkout.pay_button_amount', ['amount' => number_format($resumeTotal)]) }}</span>
                </button>
            </aside>
        </form>
    @elseif ($paymentConfirming)
        {{-- Stripe says the payment is genuinely in flight: never offer a
        card form; the request page confirms it automatically. --}}
        <div class="mt-6 max-w-2xl rounded-card border border-brand/20 bg-brand-tint p-5">
            <h2 class="flex items-center gap-2 text-[15px] font-semibold text-brand-deep">
                <span class="inline-flex text-brand">{!! $spinner !!}</span>
                {{ __('buyer.checkout.payment_confirming_heading') }}
            </h2>
            <p class="mt-1 text-sm text-ink-muted">{{ __('buyer.checkout.payment_confirming_body') }}</p>
            <a href="{{ route('buyer.requests.show', $partRequest->id) }}" class="mt-3 inline-flex text-sm font-semibold text-brand hover:underline">
                {{ __('buyer.checkout.back_to_request') }} &rarr;
            </a>
        </div>
    @elseif (! $isEligible)
        <div class="mt-6 max-w-2xl rounded-card border border-[#f3d48b] bg-[#fff3d6] p-5">
            <p class="text-sm text-[#8a4b00]">
                {{ $partRequest->status === \App\Enums\RequestStatus::AwaitingPayment
                    ? __('buyer.checkout.awaiting_payment')
                    : __('buyer.checkout.not_eligible') }}
            </p>
            <a href="{{ route('buyer.requests.show', $partRequest->id) }}" class="mt-3 inline-flex text-sm font-semibold text-brand hover:underline">
                {{ __('buyer.checkout.back_to_request') }} &rarr;
            </a>
        </div>
    @else
        {{-- The Alpine/Stripe.js-driven form only takes over once an
        address is actually selected -- pre-selected automatically for any
        buyer who already has one (Checkout::mount()), so this only
        affects a buyer with zero saved addresses. Until then this stays
        the plain wire:submit form: nothing Stripe-related exists yet (see
        the Card details section below), so a normal validation re-render
        is completely safe, and pay() itself reports the "select an
        address" error the classic way in that state (see its own
        $protectCardForm docblock). This is what keeps the buyer from
        ever reaching the card step without an address already
        chosen -- rather than filling in card details first and only
        being told afterward. --}}
        <form
            @if ($cardStepReady)
                x-data="stripeCheckoutForm({
                    publishableKey: @js($stripePublishableKey),
                })"
                x-init="init()"
                @submit.prevent="cardMounted ? submit() : proceedToPayment()"
            @else
                {{-- pay() is handed the total the buyer is looking at
                (re-rendered on every shipping-method change), so it can
                refuse rather than charge anything else. --}}
                wire:submit="{{ $partRequest->is_free ? 'confirmFree' : 'pay('.($checkoutTotal ?? 'null').')' }}"
            @endif
            class="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_360px]"
        >
            <div class="space-y-6">
                @if ($partRequest->is_free)
                    {{-- 無償 (free) flow (CLAUDE.md §14 Phase 4 slice 5): no fee
                    breakdown, no payment section -- there's nothing to pay.
                    Sits above the address card: its copy says "below". --}}
                    <div class="rounded-card border border-success/30 bg-[#e2f4e8] p-4">
                        <p class="text-sm text-[#17603a]">{{ __('buyer.checkout.free_order_note') }}</p>
                    </div>
                @endif

                {{-- 1. Shipping address --}}
                <x-ui.card>
                    <x-buyer.checkout-step number="1">{{ __('buyer.checkout.address_section') }}</x-buyer.checkout-step>

                    @if ($addresses->isEmpty() && ! $showNewAddressForm)
                        <p class="mt-3 text-sm text-ink-muted">{{ __('buyer.checkout.no_addresses') }}</p>
                    @else
                        <div class="mt-4 grid gap-3 sm:grid-cols-2">
                            @foreach ($addresses as $address)
                                {{-- Highlighting is pure CSS (has-checked:),
                                not a PHP-computed class -- it must update the
                                instant the buyer clicks a different radio, with
                                no network round trip. Once the card step is
                                reached ($cardStepReady), switching addresses
                                uses a *deferred* wire:model precisely so it
                                doesn't cause one: any round trip re-renders the
                                component, and once the Payment Element is
                                actually mounted, Livewire's morph would reset
                                its mount <div> back to its empty, server-
                                rendered state, wiping the mounted Stripe form
                                out from under the buyer (the same bug class as
                                pay()'s own $protectCardForm guard). The buyer's
                                eventual choice still reaches the server
                                correctly -- $wire.proceedToPayment() syncs
                                whatever's deferred along with the method call
                                itself. Before the card step is reached (no
                                address chosen yet), .live is exactly what's
                                needed instead: selecting an address must
                                trigger an immediate re-render, since that's
                                what reveals the card step/lifts the "please
                                select an address" block in the first place.
                                Selected = a 2px brand edge (border + 1px ring,
                                so the card doesn't shift) on the brand tint. --}}
                                <label wire:key="address-{{ $address->id }}" class="flex cursor-pointer items-start gap-3 rounded-card border border-line p-4 text-sm transition has-checked:border-brand has-checked:bg-brand-tint has-checked:ring-1 has-checked:ring-brand has-disabled:cursor-not-allowed has-disabled:opacity-60">
                                    {{-- name= is required for the browser's own
                                    native radio-group exclusivity: previously
                                    this relied on Livewire's live round trip to
                                    re-render every radio's checked state from
                                    the server on every click, which masked the
                                    missing attribute. A deferred wire:model
                                    (above) skips that round trip entirely, so
                                    the browser itself must be the one enforcing
                                    "only one checked at a time" now.
                                    :disabled="cardMounted" -- once the real
                                    PaymentIntent has been created
                                    (proceedToPayment()), the shipping address
                                    is already permanently snapshotted onto the
                                    request (CheckoutAction's own
                                    SnapshotShippingAddressAction, inside the
                                    same DB transaction as the charge) -- so
                                    switching the radio at that point would look
                                    like it worked but silently do nothing.
                                    Disabling it is the honest UI. --}}
                                    <input type="radio" name="selectedAddressId" wire:model{{ $cardStepReady ? '' : '.live' }}="selectedAddressId" value="{{ $address->id }}" class="mt-0.5 text-brand focus:ring-brand" @if ($cardStepReady) :disabled="cardMounted" @endif>
                                    <span class="min-w-0">
                                        <span class="flex flex-wrap items-center gap-2">
                                            <span class="font-semibold text-ink">{{ $address->recipient_name }}</span>
                                            @if ($address->is_default)
                                                <span class="rounded-full bg-brand-tint px-2 py-0.5 text-[11px] font-semibold text-brand-deep">{{ __('buyer.address_book.default_badge') }}</span>
                                            @endif
                                        </span>
                                        <span class="mt-1 block text-ink-muted">
                                            {{ $address->postal_code }}, {{ $address->country->name }}@if ($address->state), {{ $address->state }}@endif, {{ $address->city }}, {{ $address->address_line1 }}
                                        </span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                    @error('selectedAddressId') <p class="mt-2 text-sm text-danger">{{ $message }}</p> @enderror

                    <button type="button" wire:click="toggleNewAddressForm" class="mt-4 text-sm font-semibold text-brand hover:text-brand-deep">
                        {{ $showNewAddressForm ? __('buyer.checkout.cancel_new_address_button') : __('buyer.checkout.add_new_address_button') }}
                    </button>

                    @if ($showNewAddressForm)
                        <div class="mt-4 space-y-4 rounded-card border border-line bg-canvas p-4">
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="recipient_name" class="block text-[13px] font-semibold text-ink">
                                        {{ __('buyer.address_book.recipient_name_label') }} <x-required-mark />
                                    </label>
                                    <input id="recipient_name" type="text" wire:model="recipient_name" class="{{ $inputClass }}">
                                    @error('recipient_name') <p class="mt-1.5 text-sm text-danger">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label for="phone" class="block text-[13px] font-semibold text-ink">
                                        {{ __('buyer.address_book.phone_label') }} <x-required-mark />
                                    </label>
                                    <input id="phone" type="text" wire:model="phone" class="{{ $inputClass }}">
                                    @error('phone') <p class="mt-1.5 text-sm text-danger">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="country_id" class="block text-[13px] font-semibold text-ink">
                                        {{ __('buyer.address_book.country_label') }} <x-required-mark />
                                    </label>
                                    <select id="country_id" wire:model="country_id" class="{{ $inputClass }}">
                                        <option value="">{{ __('buyer.address_book.country_placeholder_option') }}</option>
                                        @foreach ($countryOptions as $id => $name)
                                            <option value="{{ $id }}">{{ $name }}</option>
                                        @endforeach
                                    </select>
                                    @error('country_id') <p class="mt-1.5 text-sm text-danger">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label for="postal_code" class="block text-[13px] font-semibold text-ink">
                                        {{ __('buyer.address_book.postal_code_label') }} <x-required-mark />
                                    </label>
                                    <input id="postal_code" type="text" wire:model="postal_code" class="{{ $inputClass }}">
                                    @error('postal_code') <p class="mt-1.5 text-sm text-danger">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="state" class="block text-[13px] font-semibold text-ink">{{ __('buyer.address_book.state_label') }}</label>
                                    <input id="state" type="text" wire:model="state" class="{{ $inputClass }}">
                                    @error('state') <p class="mt-1.5 text-sm text-danger">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label for="city" class="block text-[13px] font-semibold text-ink">
                                        {{ __('buyer.address_book.city_label') }} <x-required-mark />
                                    </label>
                                    <input id="city" type="text" wire:model="city" class="{{ $inputClass }}">
                                    @error('city') <p class="mt-1.5 text-sm text-danger">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <div>
                                <label for="address_line1" class="block text-[13px] font-semibold text-ink">
                                    {{ __('buyer.address_book.address_line1_label') }} <x-required-mark />
                                </label>
                                <input id="address_line1" type="text" wire:model="address_line1" class="{{ $inputClass }}">
                                @error('address_line1') <p class="mt-1.5 text-sm text-danger">{{ $message }}</p> @enderror
                            </div>

                            <div>
                                <label for="address_line2" class="block text-[13px] font-semibold text-ink">{{ __('buyer.address_book.address_line2_label') }}</label>
                                <input id="address_line2" type="text" wire:model="address_line2" class="{{ $inputClass }}">
                                @error('address_line2') <p class="mt-1.5 text-sm text-danger">{{ $message }}</p> @enderror
                            </div>

                            <x-ui.button wire:click="addAddress" busy-target="addAddress">
                                {{ __('buyer.checkout.save_new_address_button') }}
                            </x-ui.button>
                        </div>
                    @endif
                </x-ui.card>

                @unless ($partRequest->is_free)
                    {{-- 2. Shipping method -- chosen before "Proceed to payment",
                    because the PaymentIntent is created for the total that
                    includes this fee. wire:model.live: each change re-renders
                    the fee and total from the server (ShippingFeeService),
                    safe because nothing is mounted yet. Once the card form is
                    mounted (cardMounted) the method is already snapshotted
                    and the radios are disabled -- the same lock as the
                    address radios above. --}}
                    <x-ui.card>
                        <x-buyer.checkout-step number="2">{{ __('buyer.checkout.shipping_method_section') }}</x-buyer.checkout-step>

                        <div class="mt-4 space-y-2">
                            @foreach (\App\Enums\ShippingMethod::cases() as $method)
                                @php
                                    $fee = $shippingFees[$method->value] ?? null;
                                @endphp
                                <label wire:key="shipping-method-{{ $method->value }}" class="flex cursor-pointer items-center justify-between gap-3 rounded-card border border-line px-4 py-3 text-sm transition has-checked:border-brand has-checked:bg-brand-tint has-checked:ring-1 has-checked:ring-brand has-disabled:cursor-not-allowed has-disabled:opacity-60">
                                    <span class="flex items-start gap-3">
                                        <input
                                            type="radio"
                                            name="shippingMethod"
                                            wire:model.live="shippingMethod"
                                            value="{{ $method->value }}"
                                            class="mt-0.5 text-brand focus:ring-brand"
                                            @if ($cardStepReady) :disabled="cardMounted || @js($fee === null)" @elseif ($fee === null) disabled @endif
                                        >
                                        <span>
                                            <span class="font-semibold text-ink">{{ __('enums.shipping_method.'.$method->value) }}</span>
                                            <span class="mt-0.5 block text-ink-muted">{{ __('buyer.checkout.shipping_method_help.'.$method->value) }}</span>
                                        </span>
                                    </span>
                                    <span class="shrink-0 font-mono font-semibold text-ink">
                                        {{ $fee === null ? __('buyer.checkout.shipping_fee_needs_address') : '¥'.number_format($fee) }}
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        @error('shippingMethod') <p class="mt-2 text-sm text-danger">{{ $message }}</p> @enderror
                    </x-ui.card>

                    @if ($isStripeGateway)
                        {{-- 3. Payment --}}
                        <x-ui.card>
                            <div class="flex items-center justify-between gap-3">
                                <x-buyer.checkout-step number="3">{{ __('buyer.checkout.card_section') }}</x-buyer.checkout-step>
                                <span class="text-xs font-medium text-ink-faint">{{ __('buyer.checkout.powered_by_stripe') }}</span>
                            </div>

                            @if ($cardStepReady)
                                {{-- Two-phase, deliberately (CLAUDE.md §14
                                stripe integration incident writeup,
                                CONVENTIONS.md): the Payment Element mounts
                                ONLY once a real PaymentIntent exists
                                (proceedToPayment(), triggered by the buyer's
                                own submit click below), initialized directly
                                with THAT intent's client secret --
                                structurally the only intent the browser can
                                ever confirm, closing the two-intent mismatch
                                that broke webhook confirmation live. The
                                mount <div> stays in the DOM the whole time
                                (x-show, never a Blade @if) so
                                $refs.paymentElement always resolves whenever
                                proceedToPayment() actually needs it. --}}
                                <p x-show="!cardMounted" class="mt-3 text-sm text-ink-muted">{{ __('buyer.checkout.proceed_to_payment_help') }}</p>

                                <div x-show="cardMounted">
                                    <p class="mt-2 text-xs text-ink-muted">{{ __('buyer.checkout.card_section_help') }}</p>
                                    <div x-ref="paymentElement" class="mt-4"></div>
                                </div>

                                <p x-show="errorMessage" x-cloak x-text="errorMessage" class="mt-2 text-sm text-danger" role="alert"></p>
                            @else
                                {{-- No address yet -- the form above stays on
                                the plain wire:submit branch and nothing
                                Stripe-related exists, so there's nothing to
                                wipe by re-rendering. This is the upfront block
                                called for in the checkout fix: guide the buyer
                                to pick/add an address before they ever reach
                                card entry, instead of erroring after the fact. --}}
                                <p class="mt-3 rounded-field bg-[#fff3d6] px-3 py-2 text-sm text-[#8a4b00]">{{ __('buyer.checkout.address_required_for_payment') }}</p>
                            @endif

                            <p class="mt-4 border-t border-line-soft pt-3 text-xs text-ink-faint">{{ __('buyer.checkout.card_security_note') }}</p>
                        </x-ui.card>
                    @endif
                @endunless
            </div>

            {{-- Order summary sidebar: the part, the server's fee figures for
            the current choice, and the pay button. data-checkout-total is
            what the card flow sends to pay() as the total the buyer saw. --}}
            <aside class="{{ $sidebarClass }}" @unless ($partRequest->is_free) wire:loading.class="opacity-60" wire:target="shippingMethod" @endunless>
                <h2 class="text-[15px] font-semibold text-ink">{{ $partRequest->is_free ? __('buyer.checkout.summary_section_free') : __('buyer.checkout.summary_section') }}</h2>
                <x-buyer.checkout-item class="mt-4" :name="$partRequest->part_name" :thumbnail="$partThumbnail" :rank="$partRank" />

                @unless ($partRequest->is_free)
                    <dl class="mt-4 space-y-2 border-t border-line-soft pt-4 text-sm">
                        <div class="flex items-center justify-between">
                            <dt class="text-ink-muted">{{ __('buyer.checkout.summary_part_price') }}</dt>
                            <dd class="font-mono text-ink">¥{{ number_format($partRequest->buyer_price) }}</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-ink-muted">{{ __('buyer.checkout.summary_shipping_fee') }} · {{ __('enums.shipping_method.'.$shippingMethod) }}</dt>
                            <dd class="font-mono text-ink">{{ $chosenShippingFee === null ? '—' : '¥'.number_format($chosenShippingFee) }}</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-ink-muted">{{ __('buyer.checkout.summary_inspection') }}</dt>
                            <dd class="text-ink">{{ __('buyer.checkout.summary_included') }}</dd>
                        </div>
                        <div class="flex items-center justify-between border-t border-line pt-3 text-base font-bold">
                            <dt class="text-ink">{{ __('buyer.checkout.summary_total') }}</dt>
                            <dd class="font-mono text-ink" data-checkout-total="{{ $checkoutTotal }}">{{ $checkoutTotal === null ? '—' : '¥'.number_format($checkoutTotal) }}</dd>
                        </div>
                    </dl>
                    {{-- <p class="mt-3 text-xs text-ink-muted">{{ __('buyer.checkout.shipping_fee_note') }}</p> --}}
                @endunless

                @error('pay') <p class="mt-4 text-sm text-danger" role="alert">{{ $message }}</p> @enderror

                <button
                    type="submit"
                    @if ($cardStepReady)
                        :disabled="processing"
                        {{-- Also briefly disabled while a shipping-method change
                        is re-rendering the total, so the buyer clicks on the
                        figure they'll be charged. --}}
                        wire:loading.attr="disabled"
                        wire:target="shippingMethod"
                    @else
                        wire:loading.attr="disabled"
                        wire:target="{{ $partRequest->is_free ? 'confirmFree' : 'pay,shippingMethod' }}"
                        {{-- Stripe + no address yet: block the pay step itself
                        rather than let the buyer submit into a late
                        "select an address" error (see the Payment section
                        for the upfront message). --}}
                        @if ($isStripeGateway && ! $partRequest->is_free && ! $selectedAddressId) disabled @endif
                    @endif
                    class="mt-5 {{ $payButtonClass }}"
                >
                    @if ($cardStepReady)
                        {{-- Label only: "Pay ¥…" reads the total straight from
                        data-checkout-total via the form's own shownTotal(),
                        at the moment the card form mounts -- the radios lock
                        then, so that figure is final. --}}
                        <span x-show="processing" x-cloak class="inline-flex">{!! $spinner !!}</span>
                        <span x-text="processing ? @js(__('buyer.checkout.processing_button')) : (cardMounted ? (shownTotal() ? @js(__('buyer.checkout.pay_button_amount')).replace(':amount', shownTotal().toLocaleString('en-US')) : @js(__('buyer.checkout.pay_button'))) : @js(__('buyer.checkout.proceed_to_payment_button')))">{{ __('buyer.checkout.proceed_to_payment_button') }}</span>
                    @else
                        <span wire:loading.inline-flex wire:target="{{ $partRequest->is_free ? 'confirmFree' : 'pay' }}">{!! $spinner !!}</span>
                        <span>{{ $partRequest->is_free ? __('buyer.checkout.confirm_free_button') : ($checkoutTotal !== null ? __('buyer.checkout.pay_button_amount', ['amount' => number_format($checkoutTotal)]) : __('buyer.checkout.pay_button')) }}</span>
                    @endif
                </button>
            </aside>
        </form>
    @endif

    {{-- Kept inside the single root <div> for the same reason as the
    Stripe.js <script src> above -- see that comment. --}}
    @if ($isStripeGateway && ! $partRequest->is_free)
        @once
            <script>
            document.addEventListener('alpine:init', () => {
                Alpine.data('stripeCheckoutForm', (config) => ({
                    stripe: null,
                    elements: null,
                    processing: false,
                    errorMessage: '',
                    // True once the real PaymentIntent exists and its
                    // Payment Element is actually mounted (see
                    // proceedToPayment() below). Everything before this
                    // point is just "pick an address, then click
                    // through" -- no Stripe object exists yet at all.
                    cardMounted: false,
                    redirectUrl: null,

                    init() {
                        this.stripe = Stripe(config.publishableKey);
                        // A fresh checkout creates nothing until the buyer
                        // commits (see proceedToPayment()'s own comment).
                        // A resumed checkout already committed: fetch the
                        // existing intent and mount the card form right
                        // away -- resumePayment() only ever retrieves.
                        if (config.resume) {
                            this.proceedToPayment();
                        }
                    },

                    // Step 1 of 2, triggered by the buyer's own submit
                    // click while !cardMounted. Runs CheckoutAction
                    // server-side (creates the Payment row + real
                    // PaymentIntent) and, only on success, initializes
                    // Stripe Elements *directly with that PaymentIntent's
                    // client secret* -- `stripe.elements({clientSecret})`,
                    // not the account-wide "deferred" mode
                    // (`{mode: 'payment', amount, currency}`) this page
                    // used before. That distinction is the actual fix for
                    // a live bug: with deferred-mode Elements, Stripe.js
                    // computes its own eligible-payment-methods state
                    // independently of any one PaymentIntent, and a
                    // separately-passed clientSecret at confirm time is
                    // not guaranteed to be the intent that actually gets
                    // confirmed -- live testing hit exactly this: the
                    // webhook received a PaymentIntent id with no
                    // matching Payment row at all, because the browser
                    // had confirmed a *different* intent than the one
                    // CheckoutAction created and stored. Initializing
                    // Elements with the real clientSecret from the start
                    // makes that structurally impossible: there is only
                    // ever one PaymentIntent anywhere in this component's
                    // JS from this point on, and confirmPayment() below
                    // doesn't even need to pass clientSecret separately
                    // any more -- elements already carries it. See
                    // CONVENTIONS.md for the full incident writeup.
                    //
                    // This step is exactly the buyer's own "commit to
                    // paying" moment, not a side effect of merely loading
                    // the page (CheckoutAction moves part_requests.status
                    // to `awaiting_payment`) -- deliberately gated
                    // behind this explicit click rather than running from
                    // init(), so a buyer who never gets this far never
                    // triggers a charge attempt at all.
                    async proceedToPayment() {
                        if (this.processing) {
                            return;
                        }

                        this.processing = true;
                        this.errorMessage = '';

                        let result;
                        try {
                            // Resume mode re-fetches the SAME
                            // PaymentIntent; it never runs CheckoutAction.
                            // A fresh checkout sends the total the buyer
                            // is looking at, so pay() can refuse to
                            // create an intent for any other amount.
                            result = config.resume ? await this.$wire.resumePayment() : await this.$wire.pay(this.shownTotal());
                        } catch (e) {
                            this.errorMessage = @js(__('buyer.checkout.error_generic'));
                            this.processing = false;
                            return;
                        }

                        // Resume found the payment had already gone
                        // through at Stripe (and recorded it): go to the
                        // confirmed order -- never mount a card form.
                        if (result && result.paid) {
                            window.location.href = result.redirectUrl;
                            return;
                        }

                        if (result && result.error) {
                            this.errorMessage = result.error;
                            this.processing = false;
                            return;
                        }

                        if (!result || !result.clientSecret) {
                            this.processing = false;
                            return;
                        }

                        this.redirectUrl = result.redirectUrl;

                        this.elements = this.stripe.elements({
                            clientSecret: result.clientSecret,
                            appearance: {theme: 'stripe'}, // light -- this app has no dark mode (CLAUDE.md)
                            // Without this, Stripe auto-detects the card
                            // field labels/placeholders from the browser's
                            // own locale -- this app's UI is English-only
                            // (CLAUDE.md §2), so the card form must be too,
                            // regardless of the buyer's browser language.
                            locale: 'en',
                        });

                        this.elements.create('payment').mount(this.$refs.paymentElement);
                        this.cardMounted = true;
                        this.processing = false;
                    },

                    // The total currently rendered in the order summary
                    // (server-computed for the chosen shipping method).
                    shownTotal() {
                        const total = this.$root.querySelector('[data-checkout-total]')?.dataset.checkoutTotal;

                        return total ? Number(total) : null;
                    },

                    // Step 2 of 2, triggered by the buyer's own submit
                    // click once cardMounted -- confirms the SAME
                    // PaymentIntent elements was initialized with above.
                    // Never what marks the payment confirmed (CLAUDE.md
                    // §14 stripe integration) -- that's the webhook's job
                    // alone, already fired (or about to) on Stripe's own
                    // timeline, independent of anything happening in this
                    // browser tab. A decline here leaves the PaymentIntent
                    // at `requires_payment_method` on Stripe's side --
                    // safe to call confirmPayment() again with updated
                    // card details, which is exactly what a second submit
                    // click does; CheckoutAction is never re-run for a
                    // retry, only this step repeats.
                    async submit() {
                        if (this.processing) {
                            return;
                        }

                        this.processing = true;
                        this.errorMessage = '';

                        const {error: submitError} = await this.elements.submit();
                        if (submitError) {
                            this.errorMessage = submitError.message;
                            this.processing = false;
                            return;
                        }

                        // redirect: 'if_required' -- handles 3D
                        // Secure/redirect-requiring cards itself if
                        // needed; no clientSecret passed here, elements
                        // already carries the one real PaymentIntent it
                        // was created with above.
                        const {error: confirmError} = await this.stripe.confirmPayment({
                            elements: this.elements,
                            confirmParams: {return_url: this.redirectUrl},
                            redirect: 'if_required',
                        });

                        if (confirmError) {
                            this.errorMessage = confirmError.message;
                            this.processing = false;
                            return;
                        }

                        window.location.href = this.redirectUrl;
                    },
                }));
            });
            </script>
        @endonce
    @endif
</div>
