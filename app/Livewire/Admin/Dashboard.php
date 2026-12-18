<?php

namespace App\Livewire\Admin;

use App\Enums\DashboardPeriod;
use App\Enums\RequestStatus;
use App\Models\PartRequest;
use App\Services\DashboardKpis;
use App\Services\DashboardMetricsService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The admin dashboard home (CLAUDE.md §14 Phase 5) -- phase 1: the KPI
 * cards row only. Thin by design: every figure comes from
 * DashboardMetricsService (two aggregate queries: this period and the
 * like-for-like previous one); this component only picks the period and
 * pairs each card's current figure with its previous one.
 */
class Dashboard extends Component
{
    /**
     * Pipeline rows given the warm "needs your action" treatment
     * (heiwa-design-system.md §2/§3.5): the statuses where the admin is
     * the one who must move the request on.
     */
    public const NEEDS_ACTION = [RequestStatus::New, RequestStatus::Paid, RequestStatus::AtWarehouse];

    /** How many entries the Recent activity card shows. */
    public const ACTIVITY_LIMIT = 8;

    /**
     * A DashboardPeriod value; anything unknown falls back to the default.
     * Kept in the URL (?period=7d), so a reload or shared link keeps it.
     */
    #[Url(except: DashboardPeriod::DEFAULT->value)]
    public string $period = DashboardPeriod::DEFAULT->value;

    public function mount(): void
    {
        $this->authorize('viewDashboard', PartRequest::class);

        $this->period = (DashboardPeriod::tryFrom($this->period) ?? DashboardPeriod::DEFAULT)->value;
    }

    public function selectPeriod(string $period): void
    {
        $this->authorize('viewDashboard', PartRequest::class);

        $this->period = (DashboardPeriod::tryFrom($period) ?? DashboardPeriod::DEFAULT)->value;
    }

    /**
     * The six cards, in display order. `change` is the % vs the previous
     * period, or null ("—") when there's nothing to compare against.
     *
     * @return list<array{key: string, value: int|null, change: float|null}>
     */
    protected function cards(DashboardKpis $current, DashboardKpis $previous): array
    {
        $card = fn (string $key, ?int $value, ?int $previousValue) => [
            'key' => $key,
            'value' => $value,
            'change' => DashboardMetricsService::percentChange($value, $previousValue),
        ];

        return [
            $card('sales_revenue', $current->salesRevenue, $previous->salesRevenue),
            $card('gross_margin', $current->grossMargin, $previous->grossMargin),
            $card('completed_orders', $current->completedOrders, $previous->completedOrders),
            $card('average_order_value', $current->averageOrderValue(), $previous->averageOrderValue()),
            $card('average_margin_per_order', $current->averageMarginPerOrder(), $previous->averageMarginPerOrder()),
            $card('shipping_fees', $current->shippingFees, $previous->shippingFees),
        ];
    }

    /**
     * The "Needs attention" cards, in display order: where each one's
     * "View all" goes, the screen each item links to, and whether it's an
     * admin action (warm badge) or waiting on the buyer (violet). Navigation
     * only -- no new actions here.
     *
     * @return array<string, array{warm: bool, view_all: string, item_route: string}>
     */
    public static function queueLinks(): array
    {
        return [
            'buyer_approvals' => ['warm' => true, 'view_all' => route('admin.buyers.index', ['pending' => 1]), 'item_route' => 'admin.buyers.show'],
            'quotes_to_present' => ['warm' => true, 'view_all' => route('admin.requests.index', ['tab' => 'inquiring']), 'item_route' => 'admin.requests.show'],
            'paid_to_confirm' => ['warm' => true, 'view_all' => route('admin.requests.index', ['tab' => 'order_confirmed']), 'item_route' => 'admin.requests.show'],
            'awaiting_buyer' => ['warm' => false, 'view_all' => route('admin.requests.index', ['tab' => 'quoted']), 'item_route' => 'admin.requests.show'],
        ];
    }

    public function render(): View
    {
        $period = DashboardPeriod::tryFrom($this->period) ?? DashboardPeriod::DEFAULT;
        $now = CarbonImmutable::now();
        $metrics = app(DashboardMetricsService::class);
        ['current' => $current, 'previous' => $previous] = $metrics->forPeriod($period, $now);

        return view('livewire.admin.dashboard', [
            'activePeriod' => $period,
            'now' => $now,
            // Shown under the selector so "30D" etc. is never ambiguous.
            'range' => $period->range($now),
            'previousRange' => $period->previousRange($now),
            'cards' => $this->cards($current, $previous),
            'kpis' => $current,
            // Live snapshots, independent of the KPI period.
            'queues' => $metrics->needsAttention(),
            'activity' => $metrics->recentActivity(self::ACTIVITY_LIMIT),
            'topVendors' => $metrics->topVendors($now),
            'topBuyers' => $metrics->topBuyers($now),
            'people' => $metrics->people($now),
            'queueLinks' => static::queueLinks(),
            'pipeline' => $metrics->pipeline($now),
            'needsAction' => array_map(fn (RequestStatus $status) => $status->value, self::NEEDS_ACTION),
        ])->title(__('admin.dashboard.title'))
            ->layoutData(['wide' => true]);
    }
}
