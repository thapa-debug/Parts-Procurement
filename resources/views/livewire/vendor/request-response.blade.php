<div class="max-w-6xl">
    @php
        // Input look shared by every control on the quote form (§3.4).
        $controlClass = fn (string $name) => 'w-full rounded-field border bg-surface text-base font-normal text-ink outline-none '
            .'focus:border-2 focus:border-brand focus:shadow-[0_0_0_3px_rgba(41,84,166,0.14)] '
            .($errors->has($name) ? 'border-danger' : 'border-line-input');
        $labelClass = 'text-[13px] font-semibold text-ink';
        $errorClass = 'text-[13px] text-danger';
    @endphp

    {{-- Header (§3.2) --}}
    <a href="{{ route('vendor.inbox') }}" class="text-sm text-ink-muted hover:text-ink">&larr; {{ __('vendor.request_response.back_link') }}</a>
    <h1 class="mt-3 text-2xl font-[650] tracking-[-0.02em] text-ink">
        {{ $myResponse ? __('vendor.request_response.heading_replied') : __('vendor.request_response.heading_create') }}
    </h1>

    {{-- Only ever set for the vendor this order was confirmed to -- see
    RequestResponse::render(). Leg 1 of fulfilment lives here too: the
    "mark as shipped / handed over" form while the order waits on them
    (design 10b), then a read-only record of it (design 10c). --}}
    @if ($deliveryAddress)
        @php
            $shippedAt = $deliveryAddress->vendor_shipped_at;
            $handedOver = $shippedAt && $deliveryAddress->vendor_tracking === null;
            $receivedAt = $deliveryAddress->received_at_warehouse_at;
            [$badge, $heading, $help] = match (true) {
                $receivedAt !== null => ['ship.received_badge', 'ship.received_heading', 'ship.received_help'],
                $shippedAt !== null => ['ship.shipped_badge', $handedOver ? 'ship.handed_over_heading' : 'ship.shipped_heading', 'ship.shipped_help'],
                default => ['confirmed_badge', 'confirmed_heading', 'confirmed_help'],
            };
        @endphp
        <section class="mt-6 overflow-hidden rounded-card border border-success/30 bg-surface">
            <div class="border-b border-success/20 bg-[#e2f4e8] px-6 py-4">
                <span class="inline-flex items-center gap-1 rounded-full bg-success px-2.5 py-0.5 text-xs font-semibold text-white">
                    <svg class="size-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M16.7 5.3a1 1 0 010 1.4l-7.5 7.5a1 1 0 01-1.4 0l-3.5-3.5a1 1 0 111.4-1.4l2.8 2.8 6.8-6.8a1 1 0 011.4 0z" clip-rule="evenodd" />
                    </svg>
                    {{ __('vendor.request_response.'.$badge) }}
                </span>
                <h2 class="mt-2 text-[17px] font-semibold text-[#17603a]">{{ __('vendor.request_response.'.$heading) }}</h2>
                <p class="mt-0.5 text-sm text-ink-muted">{{ __('vendor.request_response.'.$help) }}</p>
            </div>

            @if ($shippedAt)
                {{-- Design 10c: what they told us, read-only. --}}
                <div class="p-6">
                    <h3 class="text-xs font-semibold tracking-wide text-ink-muted uppercase">{{ __('vendor.request_response.ship.summary_heading') }}</h3>
                    <dl class="mt-3 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                        <div class="flex justify-between gap-4 border-b border-line-soft pb-2">
                            <dt class="text-ink-muted">{{ __('vendor.request_response.ship.method_label') }}</dt>
                            <dd class="text-right font-medium text-ink">{{ __($handedOver ? 'vendor.request_response.ship.mode_handover' : 'vendor.request_response.ship.mode_ship') }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 border-b border-line-soft pb-2">
                            <dt class="text-ink-muted">{{ __('vendor.request_response.ship.shipped_at_label') }}</dt>
                            <dd class="text-right font-medium text-ink">{{ $shippedAt->format('Y-m-d H:i') }}</dd>
                        </div>
                        @unless ($handedOver)
                            <div class="flex justify-between gap-4 border-b border-line-soft pb-2">
                                <dt class="text-ink-muted">{{ __('vendor.request_response.ship.carrier_label') }}</dt>
                                <dd class="text-right font-medium text-ink">{{ \App\Support\Carrier::label($deliveryAddress->vendor_carrier) }}</dd>
                            </div>
                            <div class="flex justify-between gap-4 border-b border-line-soft pb-2">
                                <dt class="text-ink-muted">{{ __('vendor.request_response.ship.tracking_label') }}</dt>
                                <dd class="text-right font-mono font-medium break-all text-ink">{{ $deliveryAddress->vendor_tracking }}</dd>
                            </div>
                        @endunless
                        <div class="flex justify-between gap-4 border-b border-line-soft pb-2">
                            <dt class="text-ink-muted">{{ __('vendor.request_response.ship.invoice_summary_label') }}</dt>
                            <dd class="text-right font-medium text-ink">
                                @if ($deliveryAddress->vendor_invoice_path)
                                    <a href="{{ route('vendor.inbox.invoice', $deliveryAddress) }}" class="text-brand hover:underline">{{ __('vendor.request_response.ship.invoice_link') }}</a>
                                @else
                                    {{ __('vendor.request_response.ship.invoice_none') }}
                                @endif
                            </dd>
                        </div>
                        @if ($receivedAt)
                            <div class="flex justify-between gap-4 border-b border-line-soft pb-2">
                                <dt class="text-ink-muted">{{ __('vendor.request_response.ship.received_at_label') }}</dt>
                                <dd class="text-right font-medium text-ink">{{ $receivedAt->format('Y-m-d H:i') }}</dd>
                            </div>
                        @endif
                    </dl>
                </div>
            @else
            <div class="grid gap-6 p-6 sm:grid-cols-2">
                <div x-data="{ copied: false }">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-xs font-semibold tracking-wide text-ink-muted uppercase">{{ __('vendor.request_response.delivery_section') }}</h3>
                        <button
                            type="button"
                            x-on:click="navigator.clipboard.writeText($refs.address.innerText.trim()).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"
                            class="rounded-field px-2 py-1 text-xs font-semibold text-brand hover:bg-brand-tint focus:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                        >
                            <span x-show="! copied">{{ __('vendor.request_response.copy_address') }}</span>
                            <span x-show="copied" x-cloak>{{ __('vendor.request_response.copied') }}</span>
                        </button>
                    </div>
                    <div x-ref="address" class="mt-2 rounded-field border border-line-soft bg-canvas p-4 text-sm leading-relaxed text-ink">
                        <x-receiving-address :part-request="$deliveryAddress" />
                    </div>
                </div>

                <div>
                    <h3 class="text-xs font-semibold tracking-wide text-ink-muted uppercase">{{ __('vendor.request_response.next_steps_heading') }}</h3>
                    @php
                        $steps = array_values(array_filter([
                            __('vendor.request_response.next_step_deliver.'.$deliveryMethod->value),
                            $myResponse?->cost_price ? __('vendor.request_response.next_step_invoice', ['price' => number_format($myResponse->cost_price)]) : null,
                            __('vendor.request_response.next_step_reference', ['request_code' => $partRequest->request_code]),
                        ]));
                    @endphp
                    <ol class="mt-2 space-y-3">
                        @foreach ($steps as $step)
                            <li class="flex gap-3 text-sm text-ink">
                                <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-success text-xs font-bold text-white" aria-hidden="true">{{ $loop->iteration }}</span>
                                <span class="pt-0.5">{{ $step }}</span>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </div>
            @endif

            @if ($canMarkShipped && ! $blockedReason)
                {{-- Design 10b 発送登録: Leg 1, shaped by the vendor's own
                delivery_method -- carry: hand-over only; deliver: ship only;
                both: they choose for this order. --}}
                <form wire:submit="markShipped" wire:confirm="{{ __('vendor.request_response.ship.confirm') }}" class="space-y-5 border-t border-line-soft p-6">
                    <div>
                        <h3 class="text-[15px] font-semibold text-ink">{{ __('vendor.request_response.ship.form_heading') }}</h3>
                        <p class="mt-0.5 text-[13px] text-ink-muted">{{ __('vendor.request_response.ship.form_help') }}</p>
                    </div>

                    @if ($deliveryMethod->allowsHandOver() && $deliveryMethod->allowsShipping())
                        <fieldset>
                            <legend class="{{ $labelClass }}">{{ __('vendor.request_response.ship.mode_label') }} <x-required-mark /></legend>
                            <div class="mt-1.5 grid gap-2 sm:grid-cols-2">
                                @foreach (['ship', 'handover'] as $mode)
                                    <label class="flex cursor-pointer flex-col rounded-field border border-line-input bg-surface px-3.5 py-3 transition hover:border-brand/40 has-checked:border-2 has-checked:border-brand has-checked:bg-brand-tint has-focus-visible:ring-2 has-focus-visible:ring-brand/40">
                                        <input type="radio" wire:model.live="ship_mode" value="{{ $mode }}" class="sr-only">
                                        <span class="text-sm font-semibold text-ink">{{ __('vendor.request_response.ship.mode_'.$mode) }}</span>
                                        <span class="mt-0.5 text-xs text-ink-muted">{{ __('vendor.request_response.ship.mode_'.$mode.'_help') }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @elseif ($deliveryMethod->allowsHandOver())
                        <p class="rounded-field bg-brand-tint px-3.5 py-3 text-sm text-ink">{{ __('vendor.request_response.ship.mode_handover_help') }}</p>
                    @endif
                    @error('ship_mode')
                        <p class="{{ $errorClass }}">{{ $message }}</p>
                    @enderror

                    @if ($ship_mode === 'ship')
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="flex flex-col gap-1.5">
                                <label for="vendor_carrier" class="{{ $labelClass }}">{{ __('vendor.request_response.ship.carrier_label') }} <x-required-mark /></label>
                                <select id="vendor_carrier" wire:model.live="vendor_carrier" class="{{ $controlClass('vendor_carrier') }} h-[46px] px-3.5">
                                    <option value="">{{ __('vendor.request_response.ship.carrier_placeholder') }}</option>
                                    @foreach ($domesticCarriers as $carrierKey)
                                        <option value="{{ $carrierKey }}">{{ __('carriers.'.$carrierKey) }}</option>
                                    @endforeach
                                </select>
                                @error('vendor_carrier')
                                    <p class="{{ $errorClass }}">{{ $message }}</p>
                                @enderror
                            </div>

                            <x-ui.field
                                name="vendor_tracking"
                                :label="__('vendor.request_response.ship.tracking_label')"
                                required
                                wire:model="vendor_tracking"
                                autocomplete="off"
                                class="font-mono"
                            />

                            @if ($vendor_carrier === 'other')
                                <x-ui.field
                                    name="vendor_carrier_other"
                                    :label="__('vendor.request_response.ship.carrier_other_label')"
                                    required
                                    wire:model="vendor_carrier_other"
                                />
                            @endif
                        </div>
                    @endif

                    <div class="flex flex-col gap-1.5">
                        <label for="vendor_invoice" class="{{ $labelClass }}">{{ __('vendor.request_response.ship.invoice_label') }}</label>
                        <input
                            id="vendor_invoice"
                            type="file"
                            wire:model="vendor_invoice"
                            accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                            class="block w-full text-sm text-ink-muted file:mr-3 file:h-10 file:rounded-field file:border file:border-line-input file:bg-white file:px-4 file:text-sm file:font-[550] file:text-ink hover:file:bg-canvas"
                        >
                        <p class="text-xs text-ink-muted">{{ __('vendor.request_response.ship.invoice_help') }}</p>
                        <p wire:loading wire:target="vendor_invoice" class="text-xs text-ink-muted">{{ __('vendor.request_response.ship.invoice_uploading') }}</p>
                        @error('vendor_invoice')
                            <p class="{{ $errorClass }}">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex justify-end border-t border-line-soft pt-5">
                        <x-ui.button
                            type="submit"
                            size="lg"
                            busy-target="markShipped,vendor_invoice"
                        >
                            {{ __($ship_mode === 'handover' ? 'vendor.request_response.ship.submit_handover' : 'vendor.request_response.ship.submit_ship') }}
                        </x-ui.button>
                    </div>
                </form>
            @endif
        </section>
    @endif

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[320px_minmax(0,1fr)]">
        {{-- Left: what's being asked for, and the one-tap no-stock reply. --}}
        <aside class="space-y-4">
            <x-ui.card>
                <p class="font-mono text-[13px] font-semibold text-ink-muted">{{ $partRequest->request_code }}</p>
                <h2 class="mt-1 text-[17px] font-semibold text-ink">{{ $partRequest->part_name }}</h2>
                <p class="mt-0.5 text-xs text-ink-faint">{{ __('vendor.request_response.requested_at_label') }} {{ $partRequest->created_at->format('Y-m-d H:i') }}</p>

                <dl class="mt-4 space-y-3 border-t border-line-soft pt-4 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-ink-muted">{{ __('vendor.request_response.maker_label') }}</dt>
                        <dd class="text-right font-medium text-ink">{{ $partRequest->maker->name }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-ink-muted">{{ __('vendor.request_response.car_model_label') }}</dt>
                        <dd class="text-right font-medium text-ink">{{ $partRequest->car_model }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="shrink-0 text-ink-muted">{{ __('vendor.request_response.vin_label') }}</dt>
                        <dd class="text-right font-mono font-medium break-all text-ink">{{ $partRequest->vin }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="shrink-0 text-ink-muted">{{ __('vendor.request_response.oem_part_number_label') }}</dt>
                        <dd class="text-right font-mono font-medium break-all text-ink">{{ $partRequest->oem_part_number ?? __('vendor.request_response.not_provided') }}</dd>
                    </div>
                    <div>
                        <dt class="text-ink-muted">{{ __('vendor.request_response.reference_url_label') }}</dt>
                        <dd class="mt-0.5 font-medium text-ink">
                            @if ($partRequest->reference_url)
                                <a href="{{ $partRequest->reference_url }}" target="_blank" rel="noopener noreferrer" class="break-all text-brand hover:underline">{{ $partRequest->reference_url }}</a>
                            @else
                                {{ __('vendor.request_response.not_provided') }}
                            @endif
                        </dd>
                    </div>
                </dl>

                @if ($partRequest->memo)
                    <div class="mt-4 rounded-field bg-brand-tint p-3">
                        <p class="text-xs font-semibold text-brand-deep">{{ __('vendor.request_response.note_box_label') }}</p>
                        <p class="mt-1 text-sm whitespace-pre-line text-ink">{{ $partRequest->memo }}</p>
                    </div>
                @endif
            </x-ui.card>

            @if (! $blockedReason && ! $myResponse)
                <x-ui.card>
                    <h2 class="text-[15px] font-semibold text-ink">{{ __('vendor.request_response.no_stock_section') }}</h2>
                    <p class="mt-1 text-[13px] text-ink-muted">{{ __('vendor.request_response.no_stock_help') }}</p>
                    <button
                        type="button"
                        wire:click="sendNoStock"
                        wire:confirm="{{ __('vendor.request_response.no_stock_confirm') }}"
                        wire:loading.attr="disabled"
                        wire:target="sendNoStock"
                        class="mt-4 inline-flex h-10 w-full items-center justify-center rounded-field border border-danger/30 bg-white px-4 text-sm font-semibold text-danger transition hover:bg-[#fdeceb] disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {{ __('vendor.request_response.no_stock_button') }}
                    </button>
                </x-ui.card>
            @endif
        </aside>

        {{-- Right: the quote form, or what replaced it. --}}
        <div>
            @if ($blockedReason)
                <div class="flex items-start gap-3 rounded-card border border-[#f3d48b] bg-[#fff3d6] p-5">
                    <svg class="mt-0.5 size-5 shrink-0 text-[#8a4b00]" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495ZM10 5a.75.75 0 0 1 .75.75v3.5a.75.75 0 0 1-1.5 0v-3.5A.75.75 0 0 1 10 5Zm0 9a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd" />
                    </svg>
                    <div>
                        <h2 class="text-sm font-semibold text-[#8a4b00]">{{ __('vendor.request_response.blocked.'.$blockedReason.'_heading') }}</h2>
                        <p class="mt-1 text-sm text-[#8a4b00]">{{ __('vendor.request_response.blocked.'.$blockedReason.'_body') }}</p>
                    </div>
                </div>
            @elseif ($myResponse)
                <section class="rounded-card border border-success/30 bg-surface">
                    <div class="flex items-start gap-3 border-b border-success/20 bg-[#e2f4e8] px-6 py-4">
                        <svg class="mt-0.5 size-5 shrink-0 text-success" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
                        </svg>
                        <div>
                            <h2 class="text-[15px] font-semibold text-[#17603a]">{{ __('vendor.request_response.submitted_section') }}</h2>
                            {{-- "We'll contact you if selected" -- not once it already was. --}}
                            @unless ($deliveryAddress)
                                <p class="mt-0.5 text-sm text-ink-muted">{{ __('vendor.request_response.submitted_help') }}</p>
                            @endunless
                        </div>
                    </div>

                    <div class="p-6">
                        @if ($myResponse->is_no_stock)
                            <p class="text-sm font-medium text-ink">{{ __('vendor.request_response.submitted_no_stock') }}</p>
                        @else
                            <dl class="grid gap-4 sm:grid-cols-3">
                                <div>
                                    <dt class="text-[13px] text-ink-muted">{{ __('vendor.request_response.submitted_price') }}</dt>
                                    <dd class="mt-1 font-mono text-2xl font-bold text-ink">¥{{ number_format($myResponse->cost_price) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-[13px] text-ink-muted">{{ __('vendor.request_response.submitted_rank') }}</dt>
                                    <dd class="mt-1.5"><x-ui.rank-chip :rank="$myResponse->quality_rank" with-label /></dd>
                                </div>
                                <div>
                                    <dt class="text-[13px] text-ink-muted">{{ __('vendor.request_response.submitted_lead_time') }}</dt>
                                    <dd class="mt-1.5 text-sm font-medium text-ink">{{ __('enums.lead_time.'.$myResponse->lead_time->value) }}</dd>
                                </div>
                            </dl>
                        @endif
                    </div>
                </section>
            @else
                {{-- Tighter padding than <x-ui.card> -- the form is long. --}}
                <div class="rounded-card border border-line bg-surface p-5">
                    <form wire:submit="sendResponse" class="space-y-4">
                        {{-- Your price + lead time, side by side --}}
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="flex flex-col gap-1.5">
                                <label for="cost_price" class="{{ $labelClass }}">{{ __('vendor.request_response.cost_price_label') }} <x-required-mark /></label>
                                <div class="relative">
                                    <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center font-mono text-base font-semibold text-ink-muted">¥</span>
                                    <input
                                        id="cost_price"
                                        type="number"
                                        wire:model="cost_price"
                                        placeholder="{{ __('vendor.request_response.cost_price_placeholder') }}"
                                        @error('cost_price') aria-invalid="true" @enderror
                                        class="{{ $controlClass('cost_price') }} h-12 pr-3.5 pl-8 font-mono text-lg font-semibold"
                                    >
                                </div>
                                <p class="text-xs text-ink-muted">{{ __('vendor.request_response.cost_price_help') }}</p>
                                @error('cost_price')
                                    <p class="{{ $errorClass }}">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Lead time: the existing fixed choices (LeadTime enum). --}}
                            <div class="flex flex-col gap-1.5">
                                <label for="lead_time" class="{{ $labelClass }}">{{ __('vendor.request_response.lead_time_label') }} <x-required-mark /></label>
                                <select id="lead_time" wire:model="lead_time" class="{{ $controlClass('lead_time') }} h-12 px-3.5">
                                    <option value=""></option>
                                    @foreach (\App\Enums\LeadTime::cases() as $option)
                                        <option value="{{ $option->value }}">{{ __('enums.lead_time.'.$option->value) }}</option>
                                    @endforeach
                                </select>
                                @error('lead_time')
                                    <p class="{{ $errorClass }}">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        {{-- Quality rank as selectable cards (§2.2). --}}
                        <fieldset>
                            <legend class="{{ $labelClass }}">{{ __('vendor.request_response.quality_rank_label') }} <x-required-mark /></legend>
                            <div class="mt-1.5 grid grid-cols-2 gap-2 lg:grid-cols-4">
                                @foreach (\App\Enums\QualityRank::cases() as $option)
                                    <label class="flex cursor-pointer items-start gap-2 rounded-field border border-line-input bg-surface px-2.5 py-2 transition hover:border-brand/40 has-checked:border-2 has-checked:border-brand has-checked:bg-brand-tint has-focus-visible:ring-2 has-focus-visible:ring-brand/40">
                                        <input type="radio" wire:model="quality_rank" value="{{ $option->value }}" class="sr-only">
                                        <x-ui.rank-chip :rank="$option" class="[&>span:first-child]:size-6 [&>span:first-child]:text-xs" />
                                        <span class="min-w-0">
                                            <span class="block text-[13px] leading-tight font-semibold text-ink">{{ __('ui.rank.'.$option->value) }}</span>
                                            <span class="mt-0.5 block text-[11px] leading-snug text-ink-muted">{{ \Illuminate\Support\Str::after(__('enums.quality_rank.'.$option->value), ' -- ') }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            @error('quality_rank')
                                <p class="mt-1.5 {{ $errorClass }}">{{ $message }}</p>
                            @enderror
                        </fieldset>

                        {{-- Packed weight & size --}}
                        <div class="rounded-card border border-line-soft bg-canvas px-3.5 py-3">
                            <p class="{{ $labelClass }}">{{ __('vendor.request_response.weight_dimensions_section') }} <x-required-mark /></p>
                            <p class="mt-0.5 text-xs text-ink-muted">{{ __('vendor.request_response.weight_dimensions_help') }}</p>

                            <div class="mt-2.5 grid gap-3 sm:grid-cols-[150px_minmax(0,1fr)]">
                                <div class="flex flex-col gap-1.5">
                                    <label for="weight_kg" class="text-xs font-semibold text-ink-muted">{{ __('vendor.request_response.weight_label') }}</label>
                                    <div class="relative">
                                        <input id="weight_kg" type="number" step="0.01" min="0" wire:model="weight_kg" placeholder="{{ __('vendor.request_response.weight_placeholder') }}" class="{{ $controlClass('weight_kg') }} h-10 pr-10 pl-3.5">
                                        <span class="pointer-events-none absolute inset-y-0 right-3.5 flex items-center text-xs text-ink-muted">{{ __('vendor.request_response.weight_unit') }}</span>
                                    </div>
                                    @error('weight_kg')
                                        <p class="{{ $errorClass }}">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="flex flex-col gap-1.5">
                                    <span class="text-xs font-semibold text-ink-muted">{{ __('vendor.request_response.dimensions_label') }}</span>
                                    <div class="flex items-start gap-2">
                                        @foreach (['length', 'width', 'height'] as $dimension)
                                            @if (! $loop->first)
                                                <span class="pt-2.5 text-sm text-ink-faint" aria-hidden="true">&times;</span>
                                            @endif
                                            <div class="flex-1">
                                                <div class="relative">
                                                    <input
                                                        id="{{ $dimension }}_cm"
                                                        type="number"
                                                        step="0.01"
                                                        min="0"
                                                        wire:model="{{ $dimension }}_cm"
                                                        placeholder="{{ __('vendor.request_response.'.$dimension.'_placeholder') }}"
                                                        aria-label="{{ __('vendor.request_response.'.$dimension.'_caption') }}"
                                                        class="{{ $controlClass($dimension.'_cm') }} h-10 pr-8 pl-3"
                                                    >
                                                    <span class="pointer-events-none absolute inset-y-0 right-2.5 flex items-center text-xs text-ink-muted">{{ __('vendor.request_response.dimensions_unit') }}</span>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                    @foreach (['length_cm', 'width_cm', 'height_cm'] as $field)
                                        @error($field)
                                            <p class="{{ $errorClass }}">{{ $message }}</p>
                                        @enderror
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        {{-- Condition & notes --}}
                        <div class="flex flex-col gap-1.5">
                            <label for="comment" class="{{ $labelClass }}">{{ __('vendor.request_response.comment_label') }}</label>
                            <textarea id="comment" rows="2" wire:model="comment" placeholder="{{ __('vendor.request_response.comment_placeholder') }}" class="{{ $controlClass('comment') }} px-3.5 py-2.5"></textarea>
                            @error('comment')
                                <p class="{{ $errorClass }}">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Photos --}}
                        <div
                            x-data="{
                                uploading: false,
                                uploadedCount: 0,
                                totalCount: 0,
                                isDraggingOver: false,
                                async uploadFiles(fileList) {
                                    const files = Array.from(fileList);
                                    if (files.length === 0) return;

                                    this.uploading = true;
                                    this.uploadedCount = 0;
                                    this.totalCount = files.length;

                                    // One $wire.$upload() call per file, awaited in
                                    // sequence -- never $wire.$uploadMultiple(), which
                                    // Livewire's S3 driver rejects outright. Both entry
                                    // points below (click-to-browse and drag-and-drop)
                                    // funnel through this one loop, so each call is a
                                    // genuine single-file upload (UploadManager.upload()
                                    // always sets `multiple: false`), staying S3-safe
                                    // no matter how many files arrived at once.
                                    // Sequential, not concurrent, to avoid overlapping
                                    // requests against the local dev server's
                                    // single-threaded built-in PHP server.
                                    for (const file of files) {
                                        await new Promise((resolve) => {
                                            $wire.$upload('photos', file,
                                                () => { this.uploadedCount++; resolve(); },
                                                () => { this.uploadedCount++; resolve(); },
                                            );
                                        });
                                    }

                                    this.uploading = false;
                                },
                            }"
                        >
                            <div class="flex items-center justify-between">
                                <label for="photos" class="{{ $labelClass }}">{{ __('vendor.request_response.photos_label') }} <x-required-mark /></label>
                                <span class="text-xs font-medium text-ink-muted">
                                    {{ __('vendor.request_response.photos_counter', ['count' => count($photos), 'max' => $maxPhotos]) }}
                                </span>
                            </div>
                            <p class="mt-0.5 text-xs text-ink-muted">{{ __('vendor.request_response.photos_help', ['max' => $maxPhotos]) }}</p>

                            <div class="mt-2 grid grid-cols-3 gap-2 sm:grid-cols-5">
                                @foreach ($photos as $index => $photo)
                                    <div class="relative aspect-square">
                                        <img src="{{ $photo->temporaryUrl() }}" alt="" class="size-full rounded-field border border-line object-cover">
                                        <button
                                            type="button"
                                            wire:click="removePhoto({{ $index }})"
                                            aria-label="{{ __('vendor.request_response.remove_photo') }}"
                                            class="absolute -top-2 -right-2 flex size-6 items-center justify-center rounded-full bg-ink text-sm font-bold text-white shadow hover:bg-danger"
                                        >&times;</button>
                                    </div>
                                @endforeach

                                @if (count($photos) < $maxPhotos)
                                    <label
                                        for="photos"
                                        x-on:dragover.prevent="isDraggingOver = true"
                                        x-on:dragenter.prevent="isDraggingOver = true"
                                        x-on:dragleave.prevent="isDraggingOver = false"
                                        x-on:drop.prevent="isDraggingOver = false; uploadFiles($event.dataTransfer.files)"
                                        :class="isDraggingOver ? 'border-brand bg-brand-tint' : 'border-line-input bg-canvas hover:border-brand/50'"
                                        @class([
                                            'col-span-3 flex min-h-28 cursor-pointer flex-col items-center justify-center gap-1 rounded-field border-2 border-dashed px-4 py-5 text-center transition',
                                            'sm:col-span-5' => count($photos) === 0,
                                            'sm:col-span-2' => count($photos) > 0,
                                        ])
                                    >
                                        <svg class="size-6 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5" />
                                        </svg>
                                        <span class="text-sm font-semibold text-brand">{{ __('vendor.request_response.photos_dropzone_label') }}</span>
                                        <span class="text-xs text-ink-muted">{{ __('vendor.request_response.photos_dropzone_help') }}</span>
                                        {{-- `multiple` is safe here: this input has no
                                        wire:model -- uploadFiles() above sends each
                                        chosen file as its own single upload. --}}
                                        <input
                                            id="photos"
                                            type="file"
                                            multiple
                                            accept="image/*"
                                            class="sr-only"
                                            x-on:change="uploadFiles($event.target.files); $event.target.value = ''"
                                        >
                                    </label>
                                @endif
                            </div>

                            {{-- Kept as a plain element toggled with x-show (not
                            x-if) so Livewire's morph keeps it in sync. --}}
                            <p class="mt-2 flex items-center gap-2 text-xs text-ink-muted" x-show="uploading" x-cloak>
                                <span class="size-3.5 shrink-0 animate-spin rounded-full border-2 border-current border-t-transparent" aria-hidden="true"></span>
                                {{ __('vendor.request_response.uploading') }} (<span x-text="uploadedCount"></span>/<span x-text="totalCount"></span>)
                            </p>

                            @error('photos.*')
                                <p class="mt-1.5 {{ $errorClass }}">{{ $message }}</p>
                            @enderror
                            @error('photos')
                                <p class="mt-1.5 {{ $errorClass }}">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="flex justify-end border-t border-line-soft pt-4">
                            <x-ui.button type="submit" size="lg" busy-target="sendResponse">{{ __('vendor.request_response.submit_button') }}</x-ui.button>
                        </div>
                    </form>
                </div>
            @endif
        </div>
    </div>
</div>
