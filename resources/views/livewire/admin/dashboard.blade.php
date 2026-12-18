{{--
    Admin dashboard, phase 1: the KPI cards row (the AdminDashboard board's
    KPI section). Every figure comes from DashboardMetricsService via the
    component -- this view only formats.

    Header per heiwa-design-system.md §3.2; the period selector is the
    board's segmented control (white, 1px #e6e8ec, 3px pad, 32px items,
    selected = solid brand). Cards are <x-ui.card>: label 13/500 muted,
    value 26/650 tabular-nums, then a delta chip (success / danger tints)
    and a muted sub-line.
--}}
@php
    // Yen with a proper minus sign for a negative margin (−¥3,000, not ¥-3,000).
    $yen = fn (?int $value) => $value === null ? '—' : ($value < 0 ? '−' : '').'¥'.number_format(abs($value));
    $dateFormat = 'j M Y';
    $formatRange = fn (array $range) => $range[0]->isSameDay($range[1])
        ? $range[1]->format($dateFormat)
        : __('admin.dashboard.range', ['from' => $range[0]->format($dateFormat), 'to' => $range[1]->format($dateFormat)]);
@endphp

<div>
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-[650] tracking-[-0.02em] text-ink">{{ __('admin.dashboard.title') }}</h1>
            {{-- The exact comparison window is on hover (title). --}}
            <p class="mt-1 text-sm text-ink-muted tabular-nums" title="{{ __('admin.dashboard.compared_with', ['range' => $formatRange($previousRange)]) }}">
                {{ __('admin.dashboard.subline', [
                    'today' => $now->format('l, '.$dateFormat),
                    'range' => $formatRange($range),
                    'length' => __('admin.dashboard.period_lengths.'.$activePeriod->value),
                ]) }}
            </p>
            <p class="mt-0.5 text-xs text-ink-faint">
                {{ __('admin.dashboard.basis') }}
            </p>
        </div>

        <div class="inline-flex rounded-lg border border-line bg-white p-0.75" role="group" aria-label="{{ __('admin.dashboard.period_label') }}">
            @foreach (\App\Enums\DashboardPeriod::cases() as $option)
                <button
                    type="button"
                    wire:click="selectPeriod('{{ $option->value }}')"
                    @if ($option === $activePeriod) aria-pressed="true" @else aria-pressed="false" @endif
                    @class([
                        'h-8 rounded-field px-3 text-[13px] font-semibold transition duration-150',
                        'focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-1',
                        'bg-brand text-white' => $option === $activePeriod,
                        'bg-transparent text-[#374151] hover:bg-canvas' => $option !== $activePeriod,
                    ])
                >
                    {{ __('admin.dashboard.periods.'.$option->value) }}
                </button>
            @endforeach
        </div>
    </div>

    <div
        class="mt-6 grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-4 transition-opacity"
        wire:loading.class="opacity-60"
        wire:target="selectPeriod"
    >
        @foreach ($cards as $card)
            @php
                // Card-specific context, all from the same period's figures.
                $note = match (true) {
                    $card['key'] === 'gross_margin' && $kpis->marginPercent() !== null => __('admin.dashboard.margin_of_sales', ['percent' => number_format($kpis->marginPercent(), 1)]),
                    $card['key'] === 'completed_orders' && $kpis->freeOrders > 0 => trans_choice('admin.dashboard.free_orders_note', $kpis->freeOrders, ['count' => $kpis->freeOrders, 'amount' => number_format($kpis->absorbedCost)]),
                    $card['key'] === 'average_order_value' && $kpis->freeOrders > 0 => __('admin.dashboard.paid_orders_only'),
                    default => null,
                };
            @endphp
            <x-ui.card wire:key="kpi-{{ $card['key'] }}" class="flex flex-col">
                <p class="text-[13px] font-medium text-ink-muted">{{ __('admin.dashboard.cards.'.$card['key']) }}</p>

                <p @class([
                    'mt-1.5 whitespace-nowrap text-[26px] font-[650] leading-tight tracking-[-0.01em] tabular-nums',
                    'text-[#9b1c1c]' => $card['value'] !== null && $card['value'] < 0,
                    'text-ink' => $card['value'] === null || $card['value'] >= 0,
                ])>
                    {{ $card['key'] === 'completed_orders' ? number_format($card['value']) : $yen($card['value']) }}
                </p>

                {{-- vs previous period: up is good for every card here. --}}
                <div class="mt-2.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                    @if ($card['change'] === null)
                        <span class="inline-flex items-center rounded-full bg-[#f1f3f6] px-2 py-0.5 font-semibold text-ink-muted">—</span>
                        <span class="text-ink-muted">{{ __('admin.dashboard.no_comparison') }}</span>
                    @else
                        <span @class([
                            'inline-flex items-center rounded-full px-2 py-0.5 font-semibold tabular-nums',
                            'bg-[#e2f4e8] text-[#17603a]' => $card['change'] > 0,
                            'bg-[#fdeceb] text-[#9b1c1c]' => $card['change'] < 0,
                            'bg-[#f1f3f6] text-ink-muted' => $card['change'] == 0,
                        ])>
                            @if ($card['change'] > 0)
                                ▲ {{ number_format($card['change'], 1) }}%
                            @elseif ($card['change'] < 0)
                                ▼ {{ number_format(abs($card['change']), 1) }}%
                            @else
                                0.0%
                            @endif
                        </span>
                        <span class="text-ink-muted">{{ __('admin.dashboard.vs_previous') }}</span>
                    @endif
                </div>

                @if ($note)
                    <p class="mt-2 text-xs text-ink-muted">{{ $note }}</p>
                @endif
            </x-ui.card>
        @endforeach
    </div>

    {{-- Needs attention: live queues (DashboardMetricsService::needsAttention()),
    each a count badge, "View all", and its 3 most recent items. Links only
    -- every action stays on its own screen. Admin-only page, so the buyer's
    company is fine to show here. --}}
    <section class="mt-8" aria-labelledby="needs-attention-heading">
        <h2 id="needs-attention-heading" class="text-base font-[650] text-ink">{{ __('admin.dashboard.queues.heading') }}</h2>
        <p class="mt-1 text-[13px] text-ink-muted">{{ __('admin.dashboard.queues.subline') }}</p>

        <div class="mt-4 grid grid-cols-[repeat(auto-fit,minmax(260px,1fr))] gap-4">
            @foreach ($queueLinks as $key => $link)
                @php $queue = $queues[$key]; @endphp
                <x-ui.card wire:key="queue-{{ $key }}" data-queue="{{ $key }}" class="flex flex-col">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                            <h3 class="text-[15px] font-[650] leading-snug text-ink">{{ __("admin.dashboard.queues.{$key}.title") }}</h3>
                            <span @class([
                                'inline-flex min-w-6 items-center justify-center rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums',
                                'bg-[#ffe8d9] text-[#9a3412]' => $queue->count > 0 && $link['warm'],
                                'bg-[#efebfc] text-[#5332a8]' => $queue->count > 0 && ! $link['warm'],
                                'bg-[#f1f3f6] text-ink-muted' => $queue->count === 0,
                            ])>{{ number_format($queue->count) }}</span>
                        </div>
                        <a href="{{ $link['view_all'] }}" class="shrink-0 text-[13px] font-semibold text-brand hover:text-brand-deep">
                            {{ __('admin.dashboard.queues.view_all') }}
                        </a>
                    </div>

                    @if ($queue->items->isEmpty())
                        <p class="mt-4 text-[13px] text-ink-faint">{{ __('admin.dashboard.queues.empty') }}</p>
                    @else
                        <ul class="mt-3 divide-y divide-line-soft">
                            @foreach ($queue->items as $item)
                                <li wire:key="queue-{{ $key }}-{{ $item->id }}" class="flex items-center justify-between gap-3 py-2.5">
                                    <div class="min-w-0">
                                        @if ($key === 'buyer_approvals')
                                            <p class="truncate text-[13px] font-semibold text-ink">{{ $item->company_name }}</p>
                                            <p class="mt-0.5 text-xs text-ink-muted">
                                                {{ $item->user?->name }}@if ($item->country) · {{ $item->country->name }}@endif
                                                · {{ __('admin.dashboard.queues.buyer_approvals.registered', ['ago' => $item->created_at?->diffForHumans()]) }}
                                            </p>
                                        @else
                                            <p class="truncate text-[13px] font-semibold text-ink">{{ $item->part_name }}</p>
                                            <p class="mt-0.5 text-xs text-ink-muted">
                                                <span class="font-mono">{{ $item->request_code }}</span>
                                                · {{ $item->buyer?->company_name }}
                                                @if ($key === 'quotes_to_present')
                                                    · {{ trans_choice('admin.dashboard.queues.quotes_to_present.quotes', $item->quotes_count, ['count' => $item->quotes_count]) }}
                                                @elseif ($key === 'awaiting_buyer')
                                                    · {{ __('admin.dashboard.queues.awaiting_buyer.presented', ['ago' => $item->updated_at?->diffForHumans()]) }}
                                                @endif
                                            </p>
                                        @endif
                                    </div>
                                    <a href="{{ route($link['item_route'], $item) }}" class="shrink-0 text-[13px] font-semibold text-brand hover:text-brand-deep">
                                        {{ __("admin.dashboard.queues.{$key}.action") }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.card>
            @endforeach
        </div>
    </section>

    {{-- Pipeline: open requests by status RIGHT NOW -- a live snapshot,
    not tied to the period above (DashboardMetricsService::pipeline()).
    Dot colour and label come from config/statuses.php; the needs-action
    statuses get the warm row (§3.5). Bars are relative to the largest
    count. --}}
    <div class="mt-6 grid grid-cols-1 gap-4 lg:grid-cols-2">
        <x-ui.card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-base font-[650] text-ink">{{ __('admin.dashboard.pipeline.heading') }}</h2>
                    <p class="mt-1 text-[13px] text-ink-muted tabular-nums">
                        {{ trans_choice('admin.dashboard.pipeline.subline', $pipeline->totalOpen(), ['count' => number_format($pipeline->totalOpen())]) }}
                    </p>
                </div>
                <a href="{{ route('admin.requests.index') }}" class="text-[13px] font-semibold text-brand hover:text-brand-deep">
                    {{ __('admin.dashboard.pipeline.board_link') }} <span aria-hidden="true">&rarr;</span>
                </a>
            </div>

            <ul class="mt-4 space-y-1">
                @foreach ($pipeline->open as $status => $count)
                    @php
                        $config = config("statuses.{$status}");
                        $warm = in_array($status, $needsAction, true);
                        $width = $pipeline->maxCount() === 0 ? 0 : round($count / $pipeline->maxCount() * 100, 1);
                    @endphp
                    <li
                        wire:key="pipeline-{{ $status }}"
                        data-status="{{ $status }}"
                        @class([
                            'grid grid-cols-[minmax(0,14rem)_1fr_3rem] items-center gap-3 rounded-field px-2.5 py-1.5 text-[13px]',
                            'bg-[#fff4ea]' => $warm,
                        ])
                    >
                        <span class="flex min-w-0 items-center gap-2">
                            <span class="size-2 shrink-0 rounded-full" style="background: {{ $config['dot'] }}" aria-hidden="true"></span>
                            <span @class(['truncate', 'font-semibold text-ink' => $warm, 'text-ink-muted' => ! $warm])>{{ __($config['admin_label']) }}</span>
                            @if ($warm)
                                <span class="sr-only">({{ __('admin.dashboard.pipeline.needs_action') }})</span>
                            @endif
                        </span>
                        <span class="h-2 overflow-hidden rounded-full bg-[#f1f3f6]" aria-hidden="true">
                            <span class="block h-full rounded-full" style="width: {{ $width }}%; background: {{ $config['dot'] }}"></span>
                        </span>
                        <span @class(['text-right tabular-nums', 'font-semibold text-ink' => $warm, 'text-ink' => ! $warm])>{{ number_format($count) }}</span>
                    </li>
                @endforeach
            </ul>

            <p class="mt-4 border-t border-line-soft pt-3 text-xs text-ink-muted tabular-nums">
                {{ __('admin.dashboard.pipeline.closed_footer', ['received' => number_format($pipeline->receivedLast30Days), 'failed' => number_format($pipeline->failedLast30Days)]) }}
            </p>
        </x-ui.card>

        {{-- Recent activity: the newest activity-log entries, mapped to an
        icon tile + label by ActivityFeedType (never raw log text). A static
        list for now -- it goes live once Reverb lands. Amounts are what the
        buyer paid or was quoted, never a vendor cost. --}}
        <x-ui.card data-activity-feed>
            <h2 class="text-base font-[650] text-ink">{{ __('admin.dashboard.activity.heading') }}</h2>
            <p class="mt-1 text-[13px] text-ink-muted">{{ __('admin.dashboard.activity.subline') }}</p>

            @if ($activity->isEmpty())
                <p class="mt-4 text-[13px] text-ink-muted">{{ __('admin.dashboard.activity.empty') }}</p>
            @else
                <ul class="mt-3 divide-y divide-line-soft">
                    @foreach ($activity as $item)
                        @php
                            $href = $item->request
                                ? route('admin.requests.show', $item->request)
                                : route('admin.buyers.show', $item->buyer);
                        @endphp
                        <li class="flex items-center gap-3 py-2.5" data-activity="{{ $item->type->value }}">
                            <x-ui.event-icon :tone="$item->type->tone()" :icon="$item->type->icon()" />

                            <div class="min-w-0 flex-1">
                                <a href="{{ $href }}" class="text-[13px] font-semibold text-ink hover:text-brand">{{ $item->type->label() }}</a>
                                <p class="mt-0.5 truncate text-xs text-ink-muted">
                                    @if ($item->request)
                                        <span class="font-mono">{{ $item->request->request_code }}</span>
                                        · {{ $item->request->part_name }}
                                        @if ($item->request->buyer)
                                            · {{ $item->request->buyer->company_name }}
                                        @endif
                                    @else
                                        {{ $item->buyer?->company_name }}
                                        @if ($item->buyer?->user)
                                            · {{ $item->buyer->user->name }}
                                        @endif
                                    @endif
                                </p>
                            </div>

                            <div class="shrink-0 text-right">
                                @if ($item->amount !== null)
                                    <p class="text-[13px] font-semibold text-ink tabular-nums whitespace-nowrap">¥{{ number_format($item->amount) }}</p>
                                @elseif ($item->type->isFree())
                                    <p class="text-[13px] font-semibold text-ink-muted">{{ __('admin.dashboard.activity.free') }}</p>
                                @endif
                                <time datetime="{{ $item->at->toIso8601String() }}" title="{{ $item->at->timezone('Asia/Tokyo')->isoFormat('D MMM YYYY, HH:mm') }}"
                                      class="block text-xs text-ink-faint tabular-nums whitespace-nowrap">{{ $item->at->diffForHumans() }}</time>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>
    </div>

    {{-- Top vendors / Top buyers / People: the last 30 days, a fixed
    window independent of the KPI period (DashboardMetricsService::
    topVendors(), topBuyers(), people()). Bars are relative to the top
    row. --}}
    <div class="mt-6 grid grid-cols-1 gap-4 lg:grid-cols-3">
        <x-ui.card data-panel="top-vendors">
            <h2 class="text-base font-[650] text-ink">{{ __('admin.dashboard.top_vendors.heading') }}</h2>
            <p class="mt-1 text-[13px] text-ink-muted">{{ __('admin.dashboard.top_vendors.subline') }}</p>

            @if ($topVendors->isEmpty())
                <p class="mt-4 text-[13px] text-ink-muted">{{ __('admin.dashboard.top_vendors.empty') }}</p>
            @else
                @php $topFulfilled = $topVendors->first()->fulfilled; @endphp
                <ol class="mt-4 space-y-3.5">
                    @foreach ($topVendors as $row)
                        <li data-vendor="{{ $row->vendor->id }}">
                            <div class="flex items-baseline justify-between gap-3">
                                <a href="{{ route('admin.vendors.show', $row->vendor) }}" class="truncate text-[13px] font-semibold text-ink hover:text-brand">{{ $row->vendor->company_name }}</a>
                                <span class="shrink-0 text-[13px] font-semibold text-ink tabular-nums">{{ number_format($row->fulfilled) }}</span>
                            </div>
                            <div class="mt-1.5 h-1.5 rounded-full bg-[#f1f3f6]">
                                <div class="h-1.5 rounded-full bg-brand" style="width: {{ round($row->fulfilled / $topFulfilled * 100) }}%"></div>
                            </div>
                            @if ($row->avgReplyForHumans())
                                <p class="mt-1 text-xs text-ink-muted tabular-nums">{{ __('admin.dashboard.top_vendors.avg_reply', ['time' => $row->avgReplyForHumans()]) }}</p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-ui.card>

        <x-ui.card data-panel="top-buyers">
            <h2 class="text-base font-[650] text-ink">{{ __('admin.dashboard.top_buyers.heading') }}</h2>
            <p class="mt-1 text-[13px] text-ink-muted">{{ __('admin.dashboard.top_buyers.subline') }}</p>

            @if ($topBuyers->isEmpty())
                <p class="mt-4 text-[13px] text-ink-muted">{{ __('admin.dashboard.top_buyers.empty') }}</p>
            @else
                @php $topSpend = $topBuyers->first()->spend; @endphp
                <ol class="mt-4 space-y-3.5">
                    @foreach ($topBuyers as $row)
                        <li data-buyer="{{ $row->buyer->id }}">
                            <div class="flex items-baseline justify-between gap-3">
                                <a href="{{ route('admin.buyers.show', $row->buyer) }}" class="truncate text-[13px] font-semibold text-ink hover:text-brand">{{ $row->buyer->company_name }}</a>
                                <span class="shrink-0 whitespace-nowrap text-[13px] font-semibold text-ink tabular-nums">¥{{ number_format($row->spend) }}</span>
                            </div>
                            <div class="mt-1.5 h-1.5 rounded-full bg-[#f1f3f6]">
                                <div class="h-1.5 rounded-full bg-[#15803d]" style="width: {{ round($row->spend / $topSpend * 100) }}%"></div>
                            </div>
                            <p class="mt-1 text-xs text-ink-muted tabular-nums">
                                {{ trans_choice('admin.dashboard.top_buyers.orders', $row->orders, ['count' => number_format($row->orders)]) }}@if ($row->buyer->country) · {{ $row->buyer->country->name }}@endif
                            </p>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-ui.card>

        <x-ui.card data-panel="people">
            <h2 class="text-base font-[650] text-ink">{{ __('admin.dashboard.people.heading') }}</h2>
            <p class="mt-1 text-[13px] text-ink-muted">{{ __('admin.dashboard.people.subline') }}</p>

            <dl class="mt-4 divide-y divide-line-soft">
                <div class="pb-4" data-people="buyers">
                    <dt class="text-[13px] font-medium text-ink-muted">{{ __('admin.dashboard.people.active_buyers') }} <span class="text-ink-faint">· {{ __('admin.dashboard.people.active_buyers_hint') }}</span></dt>
                    <dd class="mt-1 flex items-baseline gap-2">
                        <span class="text-[26px] font-[650] leading-none text-ink tabular-nums">{{ number_format($people->activeBuyers) }}</span>
                        <span class="text-[13px] text-ink-muted tabular-nums">
                            {{ __('admin.dashboard.people.registered', ['count' => number_format($people->registeredBuyers)]) }}
                            · {{ trans_choice('admin.dashboard.people.countries', $people->buyerCountries, ['count' => number_format($people->buyerCountries)]) }}
                        </span>
                    </dd>
                </div>
                <div class="pt-4" data-people="vendors">
                    <dt class="text-[13px] font-medium text-ink-muted">{{ __('admin.dashboard.people.active_vendors') }} <span class="text-ink-faint">· {{ __('admin.dashboard.people.active_vendors_hint') }}</span></dt>
                    <dd class="mt-1 flex items-baseline gap-2">
                        <span class="text-[26px] font-[650] leading-none text-ink tabular-nums">{{ number_format($people->activeVendors) }}</span>
                        <span class="text-[13px] text-ink-muted tabular-nums">{{ trans_choice('admin.dashboard.people.of_vendors', $people->totalVendors, ['count' => number_format($people->totalVendors)]) }}</span>
                    </dd>
                </div>
            </dl>
        </x-ui.card>
    </div>
</div>
