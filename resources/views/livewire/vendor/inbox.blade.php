<div>
    @php
        // Inquiry table layout (§3.5). Each row is its own grid, so every
        // column -- the action one included -- has a fixed track; an auto
        // track would size per row and misalign.
        $tableColumns = 'md:grid md:grid-cols-[110px_100px_minmax(0,1.2fr)_minmax(0,1fr)_170px] md:items-center md:gap-4';
        $tabs = [
            'awaiting' => ['label' => __('vendor.inbox.pending_section'), 'rows' => $pending, 'empty' => __('vendor.inbox.pending_empty')],
            'replied' => ['label' => __('vendor.inbox.responded_section'), 'rows' => $responded, 'empty' => __('vendor.inbox.responded_empty')],
        ];
        $rows = $tabs[$activeTab]['rows'];
    @endphp

    {{-- Page header (§3.2) --}}
    <h1 class="text-2xl font-[650] tracking-[-0.02em] text-ink">{{ __('vendor.inbox.heading') }}</h1>
    <p class="mt-1 text-sm text-ink-muted">{{ $subline }}</p>

    {{-- Ready to ship: orders confirmed to THIS vendor and still waiting on
    them (ordered_to_vendor), as compact rows. Where to deliver, and the
    "mark as shipped / handed over" form, are on the request page ("View
    order"). --}}
    @if ($confirmed->isNotEmpty())
        <section class="mt-6 overflow-hidden rounded-card border border-success/30 bg-surface">
            <div class="border-b border-success/20 bg-[#f2faf5] px-5 py-3.5">
                <h2 class="flex items-center gap-2 text-[15px] font-semibold text-ink">
                    {{ __('vendor.inbox.confirmed_section') }}
                    <span class="rounded-full bg-[#e2f4e8] px-2 py-0.5 text-xs font-semibold text-[#17603a]">{{ $confirmed->count() }}</span>
                </h2>
                <p class="mt-0.5 text-[13px] text-ink-muted">{{ __('vendor.inbox.confirmed_help') }}</p>
            </div>

            <ul class="divide-y divide-line-soft">
                @foreach ($confirmed as $request)
                    <li wire:key="confirmed-{{ $request->id }}" class="space-y-2 border-l-[3px] border-l-success px-5 py-3.5 text-sm md:grid md:grid-cols-[minmax(0,0.9fr)_minmax(0,1.3fr)_minmax(0,1fr)_170px] md:items-center md:gap-4 md:space-y-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center gap-1 rounded-full bg-brand px-2 py-0.5 text-xs font-semibold text-white">
                                <svg class="size-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M16.7 5.3a1 1 0 010 1.4l-7.5 7.5a1 1 0 01-1.4 0l-3.5-3.5a1 1 0 111.4-1.4l2.8 2.8 6.8-6.8a1 1 0 011.4 0z" clip-rule="evenodd" />
                                </svg>
                                {{ __('vendor.inbox.confirmed_badge') }}
                            </span>
                            <span class="font-mono text-[13px] font-semibold text-ink">{{ $request->request_code }}</span>
                        </div>
                        <div class="min-w-0">
                            <p class="truncate text-ink">{{ $request->part_name }}</p>
                            <p class="truncate text-xs text-ink-muted">{{ $request->maker->name }} {{ $request->car_model }}</p>
                        </div>
                        <p class="text-[13px] font-semibold text-ink">
                            @if ($myCosts->get($request->id))
                                {{ __('vendor.inbox.paid_amount', ['amount' => number_format($myCosts->get($request->id))]) }}
                            @endif
                        </p>
                        <div class="md:text-right">
                            <x-ui.button :href="route('vendor.inbox.show', $request)">{{ __('vendor.inbox.view_order_link') }} &rarr;</x-ui.button>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Shipped · awaiting receipt: Leg 1 done (in_transit_to_us /
    at_warehouse). Read-only -- the badge is the vendor's own status label
    (発送済み / 入荷済み); nothing to do here. --}}
    @if ($shipped->isNotEmpty())
        <section class="mt-6 overflow-hidden rounded-card border border-line bg-surface">
            <div class="border-b border-line-soft bg-[#fafbfc] px-5 py-3.5">
                <h2 class="flex items-center gap-2 text-[15px] font-semibold text-ink">
                    {{ __('vendor.inbox.shipped_section') }}
                    <span class="rounded-full bg-canvas px-2 py-0.5 text-xs font-semibold text-ink-muted">{{ $shipped->count() }}</span>
                </h2>
                <p class="mt-0.5 text-[13px] text-ink-muted">{{ __('vendor.inbox.shipped_help') }}</p>
            </div>

            <ul class="divide-y divide-line-soft">
                @foreach ($shipped as $request)
                    <li wire:key="shipped-{{ $request->id }}" class="space-y-2 px-5 py-3.5 text-sm md:grid md:grid-cols-[minmax(0,0.9fr)_minmax(0,2.3fr)_170px] md:items-center md:gap-4 md:space-y-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <x-ui.status-pill :status="$request->getAttribute('my_order_status')" audience="vendor" />
                            <span class="font-mono text-[13px] font-semibold text-ink">{{ $request->request_code }}</span>
                        </div>
                        <div class="min-w-0">
                            <p class="truncate text-ink">{{ $request->part_name }}</p>
                            <p class="truncate text-xs text-ink-muted">{{ $request->maker->name }} {{ $request->car_model }}</p>
                        </div>
                        <div class="md:text-right">
                            <a href="{{ route('vendor.inbox.show', $request) }}" class="text-sm font-semibold text-brand hover:underline">{{ __('vendor.inbox.view_order_link') }} &rarr;</a>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Inquiries: one card, two tabs (§3.6). --}}
    <section class="mt-6 overflow-hidden rounded-card border border-line bg-surface">
        <h2 class="px-5 pt-4 text-[15px] font-semibold text-ink">{{ __('vendor.inbox.inquiries_heading') }}</h2>

        <div class="mt-2 flex h-[46px] items-stretch gap-6 border-b border-line-soft px-5" role="tablist">
            @foreach ($tabs as $key => $tab)
                <button
                    type="button"
                    role="tab"
                    aria-selected="{{ $activeTab === $key ? 'true' : 'false' }}"
                    wire:click="selectTab('{{ $key }}')"
                    @class([
                        'flex items-center gap-2 text-sm transition focus:outline-none focus-visible:text-ink',
                        'font-semibold text-ink shadow-[inset_0_-2px_0_#2954a6]' => $activeTab === $key,
                        'font-medium text-ink-muted hover:text-ink' => $activeTab !== $key,
                    ])
                >
                    {{ $tab['label'] }}
                    <span @class([
                        'rounded-full px-2 py-0.5 text-xs font-semibold',
                        'bg-brand-tint text-brand-deep' => $activeTab === $key,
                        'bg-canvas text-ink-muted' => $activeTab !== $key,
                    ])>{{ $tab['rows']->count() }}</span>
                </button>
            @endforeach
        </div>

        <div role="tabpanel" wire:loading.class="opacity-60" wire:target="selectTab">
            @if ($rows->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-ink-muted">{{ $tabs[$activeTab]['empty'] }}</p>
            @else
                <div class="{{ $tableColumns }} hidden border-b border-line-soft bg-[#fafbfc] px-5 py-2 text-xs font-semibold text-ink-muted">
                    <span>{{ __('vendor.inbox.column_inquiry') }}</span>
                    <span>{{ __('vendor.inbox.column_received') }}</span>
                    <span>{{ __('vendor.inbox.column_vehicle') }}</span>
                    <span>{{ __('vendor.inbox.column_part') }}</span>
                    <span></span>
                </div>

                <ul class="divide-y divide-line-soft">
                    @foreach ($rows as $request)
                        <li wire:key="inquiry-{{ $request->id }}" class="{{ $tableColumns }} space-y-2 px-5 py-3.5 text-sm md:space-y-0">
                            <span class="font-mono text-[13px] font-semibold text-ink">{{ $request->request_code }}</span>
                            <span class="block text-[13px] text-ink-muted">{{ $request->created_at->format('Y-m-d') }}</span>
                            <div class="min-w-0">
                                <p class="truncate text-ink">{{ $request->maker->name }} {{ $request->car_model }}</p>
                                <p class="truncate font-mono text-xs text-ink-muted">{{ $request->vin }}</p>
                            </div>
                            <div class="min-w-0">
                                <p class="truncate text-ink">{{ $request->part_name }}</p>
                                @if ($request->oem_part_number)
                                    <p class="truncate font-mono text-xs text-ink-muted">{{ __('vendor.inbox.oem_label', ['number' => $request->oem_part_number]) }}</p>
                                @endif
                            </div>
                            <div class="md:text-right">
                                @if ($activeTab === 'replied')
                                    <x-ui.button variant="secondary" :href="route('vendor.inbox.show', $request)">{{ __('vendor.inbox.view_reply_link') }} &rarr;</x-ui.button>
                                @else
                                    <x-ui.button :href="route('vendor.inbox.show', $request)">{{ __('vendor.inbox.create_quote_link') }} &rarr;</x-ui.button>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    <p class="mt-6 flex items-center gap-2 text-xs text-ink-faint">
        <svg class="size-3.5 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z" clip-rule="evenodd" />
        </svg>
        {{ __('vendor.inbox.isolation_note') }}
    </p>
</div>
