<div>
    @php
        // Table layout shared by "Not answered" and "Answered" (§3.5). Each row is
        // its own grid, so every column -- the action one included -- has a
        // fixed track; an auto track would size per row and misalign.
        $tableColumns = 'md:grid md:grid-cols-[110px_100px_minmax(0,1.2fr)_minmax(0,1fr)_210px] md:items-center md:gap-4';
    @endphp

    {{-- Page header (§3.2) --}}
    <h1 class="text-2xl font-[650] tracking-[-0.02em] text-ink">{{ __('vendor.inbox.heading') }}</h1>
    <p class="mt-1 text-sm text-ink-muted">{{ $subline }}</p>

    {{-- Confirmed orders first: the vendor now has something to do
    (deliver + invoice). Only orders confirmed to THIS vendor. --}}
    @if ($confirmed->isNotEmpty())
        <section class="mt-6 overflow-hidden rounded-card border border-[#c9d6ee] bg-surface">
            <div class="border-b border-[#c9d6ee] bg-[#f5f8fd] px-5 py-3.5">
                <h2 class="text-[15px] font-semibold text-ink">{{ __('vendor.inbox.confirmed_section') }}</h2>
                <p class="mt-0.5 text-[13px] text-ink-muted">{{ __('vendor.inbox.confirmed_help') }}</p>
            </div>

            <ul class="divide-y divide-line-soft">
                @foreach ($confirmed as $request)
                    <li class="flex flex-wrap items-center justify-between gap-4 px-5 py-4">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2.5">
                                <span class="inline-flex items-center gap-1 rounded-full bg-brand px-2.5 py-0.5 text-xs font-semibold text-white">
                                    <svg class="size-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                        <path fill-rule="evenodd" d="M16.7 5.3a1 1 0 010 1.4l-7.5 7.5a1 1 0 01-1.4 0l-3.5-3.5a1 1 0 111.4-1.4l2.8 2.8 6.8-6.8a1 1 0 011.4 0z" clip-rule="evenodd" />
                                    </svg>
                                    {{ __('vendor.inbox.confirmed_badge') }}
                                </span>
                                <span class="font-mono text-[13px] font-semibold text-ink">{{ $request->request_code }}</span>
                            </div>
                            <p class="mt-1.5 text-sm font-semibold text-ink">{{ $request->part_name }}</p>
                            <p class="mt-0.5 text-[13px] text-ink-muted">
                                {{ $request->maker->name }} {{ $request->car_model }}
                                @if ($request->oem_part_number)
                                    · <span class="font-mono">{{ __('vendor.inbox.oem_label', ['number' => $request->oem_part_number]) }}</span>
                                @endif
                            </p>
                            <p class="mt-1 text-[13px] text-ink-muted">{{ __('vendor.inbox.confirmed_hint') }}</p>
                        </div>

                        <x-ui.button :href="route('vendor.inbox.show', $request)">{{ __('vendor.inbox.view_order_link') }} &rarr;</x-ui.button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @foreach ([
        ['heading' => __('vendor.inbox.pending_section'), 'rows' => $pending, 'empty' => __('vendor.inbox.pending_empty'), 'replied' => false],
        ['heading' => __('vendor.inbox.responded_section'), 'rows' => $responded, 'empty' => __('vendor.inbox.responded_empty'), 'replied' => true],
    ] as $group)
        <section class="mt-6 overflow-hidden rounded-card border border-line bg-surface">
            <h2 class="flex items-center gap-2 px-5 py-3.5 text-[15px] font-semibold text-ink">
                {{ $group['heading'] }}
                <span class="rounded-full bg-canvas px-2 py-0.5 text-xs font-semibold text-ink-muted">{{ $group['rows']->count() }}</span>
            </h2>

            @if ($group['rows']->isEmpty())
                <p class="border-t border-line-soft px-5 py-8 text-center text-sm text-ink-muted">{{ $group['empty'] }}</p>
            @else
                <div class="{{ $tableColumns }} hidden border-y border-line-soft bg-[#fafbfc] px-5 py-2 text-xs font-semibold text-ink-muted">
                    <span>{{ __('vendor.inbox.column_inquiry') }}</span>
                    <span>{{ __('vendor.inbox.column_received') }}</span>
                    <span>{{ __('vendor.inbox.column_vehicle') }}</span>
                    <span>{{ __('vendor.inbox.column_part') }}</span>
                    <span class="sr-only">{{ __('vendor.inbox.create_quote_link') }}</span>
                </div>

                <ul class="divide-y divide-line-soft">
                    @foreach ($group['rows'] as $request)
                        <li class="{{ $tableColumns }} space-y-2 px-5 py-3.5 text-sm md:space-y-0">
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
                            <div class="flex items-center gap-3 md:justify-end">
                                @if ($group['replied'])
                                    <span class="rounded-full bg-canvas px-2 py-0.5 text-xs font-semibold text-ink-muted">{{ __('vendor.inbox.replied_badge') }}</span>
                                    <x-ui.button variant="secondary" :href="route('vendor.inbox.show', $request)">{{ __('vendor.inbox.view_reply_link') }} &rarr;</x-ui.button>
                                @else
                                    <x-ui.button :href="route('vendor.inbox.show', $request)">{{ __('vendor.inbox.create_quote_link') }} &rarr;</x-ui.button>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endforeach

    <p class="mt-6 flex items-center gap-2 text-xs text-ink-faint">
        <svg class="size-3.5 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z" clip-rule="evenodd" />
        </svg>
        {{ __('vendor.inbox.isolation_note') }}
    </p>
</div>
