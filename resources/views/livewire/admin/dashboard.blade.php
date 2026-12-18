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
    </div>
</div>
