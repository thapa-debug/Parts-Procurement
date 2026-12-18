<?php

namespace App\Services;

use App\Enums\ActivityFeedType;
use App\Enums\DashboardPeriod;
use App\Enums\PaymentStatus;
use App\Enums\RequestStatus;
use App\Models\BuyerProfile;
use App\Models\PartRequest;
use App\Models\PresentedQuote;
use App\Models\VendorProfile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * The admin dashboard's KPI figures (CLAUDE.md §14 Phase 5), computed with
 * one aggregate query per period -- never a per-row loop.
 *
 * Which orders count: a part_request with a CONFIRMED payment whose
 * paid_at falls in the period -- the payment half of the pay-before-
 * purchase gate (PartRequest::paymentGateOpen(), CLAUDE.md §6.3). So:
 * - awaiting_payment requests (checkout started, Stripe webhook not yet
 *   confirmed) are excluded: their payment is still pending;
 * - free (無償) orders count: ConfirmFreeOrderAction gives them a genuine
 *   ¥0 confirmed payment; is_free separates them from paid ones;
 * - procurement_failed requests still count: the money was received and
 *   is non-refundable for launch (CLAUDE.md §6.4).
 * It is an EXISTS subquery, not a join, so a request can never be counted
 * twice (e.g. a failed payment row left behind by a resumed checkout).
 *
 * Figures come from the snapshot columns on part_requests (buyer_price,
 * cost_price, shipping_fee -- CLAUDE.md §6.2), never recomputed from live
 * settings. Sales revenue is the part price only; shipping is its own KPI.
 * Soft-deleted requests are excluded (Eloquent's default scope).
 */
class DashboardMetricsService
{
    /**
     * The Pipeline panel's open statuses, in lifecycle order -- every
     * non-terminal status. received and procurement_failed are closed.
     */
    public const OPEN_STATUSES = [
        RequestStatus::New,
        RequestStatus::VendorInquiry,
        RequestStatus::Quoted,
        RequestStatus::AwaitingPayment,
        RequestStatus::Paid,
        RequestStatus::OrderedToVendor,
        RequestStatus::InTransitToUs,
        RequestStatus::AtWarehouse,
        RequestStatus::Shipped,
    ];

    /**
     * The dashboard's "Needs attention" queues -- each a live count plus
     * its $limit most recent items. Soft-deleted rows never appear (the
     * default scopes), and each queue is pinned to one open status, so a
     * closed request can't either.
     *
     * The two queues that are admin actions reuse the request board's own
     * rule (PartRequest::scopeNeedsAdminAction()), narrowed to one status,
     * so "needs action" is defined in one place:
     * - quotes_to_present: an inquiry with at least one real quote in;
     * - paid_to_confirm: paid, waiting to be confirmed to a vendor.
     * awaiting_buyer (quoted -- presented, unpaid) is waiting on the buyer,
     * and buyer_approvals are self-registered buyers not yet approved
     * (BuyerProfile::scopePendingApproval(); a deleted user's profile is
     * left out).
     *
     * Requests are ordered by updated_at: a status change saves the
     * request, so it's roughly "most recently arrived in this queue".
     *
     * @return array{buyer_approvals: DashboardQueue<BuyerProfile>, quotes_to_present: DashboardQueue<PartRequest>, paid_to_confirm: DashboardQueue<PartRequest>, awaiting_buyer: DashboardQueue<PartRequest>}
     */
    public function needsAttention(int $limit = 3): array
    {
        $requests = fn (RequestStatus $status, bool $needsAction) => PartRequest::query()
            ->when($needsAction, fn (EloquentBuilder $query) => $query->needsAdminAction())
            ->where('status', $status);

        $approvals = BuyerProfile::query()->pendingApproval()->whereHas('user');
        $toPresent = $requests(RequestStatus::VendorInquiry, true);
        $toConfirm = $requests(RequestStatus::Paid, true);
        $awaitingBuyer = $requests(RequestStatus::Quoted, false);

        return [
            'buyer_approvals' => new DashboardQueue(
                count: $approvals->count(),
                items: $approvals->clone()->with(['user:id,name,email', 'country:id,name'])->latest()->limit($limit)->get(),
            ),
            'quotes_to_present' => new DashboardQueue(
                count: $toPresent->count(),
                items: $toPresent->clone()->with('buyer:id,company_name')->withCount(PartRequest::responseCounts())->latest('updated_at')->limit($limit)->get(),
            ),
            'paid_to_confirm' => new DashboardQueue(
                count: $toConfirm->count(),
                items: $toConfirm->clone()->with('buyer:id,company_name')->latest('updated_at')->limit($limit)->get(),
            ),
            'awaiting_buyer' => new DashboardQueue(
                count: $awaitingBuyer->count(),
                items: $awaitingBuyer->clone()->with('buyer:id,company_name')->latest('updated_at')->limit($limit)->get(),
            ),
        ];
    }

    /**
     * The $limit most recent activity-log entries the feed knows how to
     * show (ActivityFeedType::LOGGED_EVENTS), newest first. An entry whose
     * request was soft-deleted -- or whose buyer's user was -- is left
     * out, same as the queues above.
     *
     * @return Collection<int, ActivityFeedItem>
     */
    public function recentActivity(int $limit = 8): Collection
    {
        return Activity::query()
            ->where(function (EloquentBuilder $query) {
                foreach (ActivityFeedType::LOGGED_EVENTS as $subjectType => $events) {
                    $query->orWhere(fn (EloquentBuilder $query) => $query
                        ->where('subject_type', $subjectType)
                        ->whereIn('event', $events));
                }
            })
            ->whereHasMorph('subject', array_keys(ActivityFeedType::LOGGED_EVENTS), function (EloquentBuilder $query, string $type) {
                match ($type) {
                    PresentedQuote::class => $query->whereHas('partRequest'),
                    BuyerProfile::class => $query->whereHas('user'),
                    default => null,
                };
            })
            ->with('subject')
            ->latest()
            ->latest('id')
            ->limit($limit)
            ->get()
            ->loadMorph('subject', [
                PartRequest::class => ['buyer:id,company_name'],
                PresentedQuote::class => ['partRequest.buyer:id,company_name'],
                BuyerProfile::class => ['user:id,name'],
            ])
            ->map(function (Activity $activity): ?ActivityFeedItem {
                $type = ActivityFeedType::fromActivity($activity);
                $subject = $activity->subject;

                if ($type === null || $activity->created_at === null) {
                    return null;
                }

                return new ActivityFeedItem(
                    type: $type,
                    at: $activity->created_at,
                    amount: $type->amount($activity),
                    request: match (true) {
                        $subject instanceof PartRequest => $subject,
                        $subject instanceof PresentedQuote => $subject->partRequest,
                        default => null,
                    },
                    buyer: $subject instanceof BuyerProfile ? $subject : null,
                );
            })
            ->filter()
            ->values();
    }

    /**
     * Open requests by status right now, and what closed in the 30 days up
     * to $now -- two grouped queries. Soft-deleted requests are excluded
     * (Eloquent's default scope).
     *
     * Closing date: a received request's delivered_at (falling back to
     * updated_at for one closed before that column existed). A
     * procurement_failed request has no dedicated timestamp yet -- nothing
     * sets that status today -- so its updated_at stands in for it.
     */
    public function pipeline(CarbonImmutable $now): DashboardPipeline
    {
        $counts = PartRequest::query()
            ->whereIn('status', array_map(fn (RequestStatus $status) => $status->value, self::OPEN_STATUSES))
            ->toBase()
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $open = [];
        foreach (self::OPEN_STATUSES as $status) {
            $open[$status->value] = (int) ($counts[$status->value] ?? 0);
        }

        $since = $now->subDays(30);
        $closed = PartRequest::query()
            ->toBase()
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? AND COALESCE(delivered_at, updated_at) >= ? THEN 1 ELSE 0 END), 0) AS received', [RequestStatus::Received->value, $since])
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? AND updated_at >= ? THEN 1 ELSE 0 END), 0) AS failed', [RequestStatus::ProcurementFailed->value, $since])
            ->whereIn('status', [RequestStatus::Received->value, RequestStatus::ProcurementFailed->value])
            ->first();

        return new DashboardPipeline(
            open: $open,
            receivedLast30Days: (int) $closed?->received,
            failedLast30Days: (int) $closed?->failed,
        );
    }

    /**
     * The period's KPIs and its like-for-like previous period's, for the
     * vs-previous comparison (two aggregate queries in total).
     *
     * @return array{current: DashboardKpis, previous: DashboardKpis}
     */
    public function forPeriod(DashboardPeriod $period, CarbonImmutable $now): array
    {
        return [
            'current' => $this->kpis(...$period->range($now)),
            'previous' => $this->kpis(...$period->previousRange($now)),
        ];
    }

    /** The window the Top vendors / Top buyers / People panels cover. */
    public const PEOPLE_WINDOW_DAYS = 30;

    /**
     * Vendors ranked by orders fulfilled in the last 30 days: requests
     * confirmed to them that reached received, dated by delivered_at
     * (updated_at for older rows without one -- same as pipeline()).
     * Reference-URL orders have no confirmed vendor, so never count.
     * Ties go to the vendor with the lower id, so the order is stable.
     *
     * @return Collection<int, DashboardTopVendor>
     */
    public function topVendors(CarbonImmutable $now, int $limit = 5): Collection
    {
        $since = $now->subDays(self::PEOPLE_WINDOW_DAYS);

        $counts = PartRequest::query()
            ->where('status', RequestStatus::Received)
            ->whereNotNull('confirmed_vendor_id')
            ->whereHas('confirmedVendor.user')
            ->whereRaw('COALESCE(delivered_at, updated_at) >= ?', [$since])
            ->toBase()
            ->selectRaw('confirmed_vendor_id, COUNT(*) AS fulfilled')
            ->groupBy('confirmed_vendor_id')
            ->orderByDesc('fulfilled')
            ->orderBy('confirmed_vendor_id')
            ->limit($limit)
            ->pluck('fulfilled', 'confirmed_vendor_id');

        $vendors = VendorProfile::query()->whereIn('id', $counts->keys())->get()->keyBy('id');
        $replyMinutes = $this->averageReplyMinutes($counts->keys()->all(), $since);

        return $counts->map(fn ($fulfilled, $vendorId) => new DashboardTopVendor(
            vendor: $vendors[$vendorId],
            fulfilled: (int) $fulfilled,
            avgReplyMinutes: $replyMinutes[$vendorId] ?? null,
        ))->values();
    }

    /**
     * Buyers ranked by spend in the last 30 days: the snapshotted
     * buyer_price of their orders whose payment was confirmed in the
     * window -- the same "paid order" the KPI cards count. A buyer whose
     * only orders were free (¥0) isn't ranked. Ties: more orders first,
     * then the lower id.
     *
     * @return Collection<int, DashboardTopBuyer>
     */
    public function topBuyers(CarbonImmutable $now, int $limit = 5): Collection
    {
        $rows = $this->paidInWindow($now)
            ->whereHas('buyer.user')
            ->toBase()
            ->selectRaw('buyer_id, COALESCE(SUM(buyer_price), 0) AS spend, COUNT(*) AS orders')
            ->groupBy('buyer_id')
            ->havingRaw('COALESCE(SUM(buyer_price), 0) > 0')
            ->orderByDesc('spend')
            ->orderByDesc('orders')
            ->orderBy('buyer_id')
            ->limit($limit)
            ->get();

        $buyers = BuyerProfile::query()
            ->with('country:id,name')
            ->whereIn('id', $rows->pluck('buyer_id'))
            ->get()
            ->keyBy('id');

        return $rows->map(fn (object $row) => new DashboardTopBuyer(
            buyer: $buyers[$row->buyer_id],
            spend: (int) $row->spend,
            orders: (int) $row->orders,
        ))->values();
    }

    public function people(CarbonImmutable $now): DashboardPeople
    {
        $since = $now->subDays(self::PEOPLE_WINDOW_DAYS);
        $buyers = BuyerProfile::query()->whereHas('user');
        $vendors = VendorProfile::query()->whereHas('user');

        return new DashboardPeople(
            activeBuyers: $this->paidInWindow($now)->whereHas('buyer.user')->distinct()->count('buyer_id'),
            registeredBuyers: (clone $buyers)->count(),
            buyerCountries: (clone $buyers)->whereNotNull('country_id')->distinct()->count('country_id'),
            activeVendors: (clone $vendors)
                ->whereHas('responses', fn (EloquentBuilder $query) => $query
                    ->where('is_no_stock', false)
                    ->where('created_at', '>=', $since)
                    ->whereHas('partRequest'))
                ->count(),
            totalVendors: (clone $vendors)->count(),
        );
    }

    /**
     * Requests whose payment was confirmed in the 30 days up to $now.
     *
     * @return EloquentBuilder<PartRequest>
     */
    private function paidInWindow(CarbonImmutable $now): EloquentBuilder
    {
        $since = $now->subDays(self::PEOPLE_WINDOW_DAYS);

        return PartRequest::query()->whereExists(function (Builder $query) use ($since, $now) {
            $query->selectRaw('1')
                ->from('payments')
                ->whereColumn('payments.part_request_id', 'part_requests.id')
                ->where('payments.status', PaymentStatus::Confirmed->value)
                ->where('payments.paid_at', '>=', $since)
                ->where('payments.paid_at', '<', $now);
        });
    }

    /**
     * Per vendor, the mean time from being invited (request_vendor) to
     * sending a real quote, over quotes sent since $since. Averaged in PHP
     * over a handful of rows -- portable, where a SQL date difference
     * differs between MySQL and sqlite.
     *
     * @param  list<int|string>  $vendorIds
     * @return array<int, int> vendor id => minutes
     */
    private function averageReplyMinutes(array $vendorIds, CarbonImmutable $since): array
    {
        if ($vendorIds === []) {
            return [];
        }

        return DB::table('vendor_responses')
            ->join('request_vendor', fn ($join) => $join
                ->on('request_vendor.part_request_id', '=', 'vendor_responses.part_request_id')
                ->on('request_vendor.vendor_id', '=', 'vendor_responses.vendor_id'))
            ->join('part_requests', 'part_requests.id', '=', 'vendor_responses.part_request_id')
            ->whereNull('part_requests.deleted_at')
            ->whereIn('vendor_responses.vendor_id', $vendorIds)
            ->where('vendor_responses.is_no_stock', false)
            ->where('vendor_responses.created_at', '>=', $since)
            ->whereNotNull('request_vendor.invited_at')
            ->get(['vendor_responses.vendor_id', 'vendor_responses.created_at', 'request_vendor.invited_at'])
            ->groupBy('vendor_id')
            ->map(fn ($replies) => (int) round($replies->avg(
                fn (object $reply) => max(0, CarbonImmutable::parse($reply->invited_at)->diffInMinutes(CarbonImmutable::parse($reply->created_at), false)),
            )))
            ->all();
    }

    /** KPI totals for orders whose payment was confirmed in [from, to). */
    public function kpis(CarbonImmutable $from, CarbonImmutable $to): DashboardKpis
    {
        $row = PartRequest::query()
            ->whereExists(function (Builder $query) use ($from, $to) {
                $query->selectRaw('1')
                    ->from('payments')
                    ->whereColumn('payments.part_request_id', 'part_requests.id')
                    ->where('payments.status', PaymentStatus::Confirmed->value)
                    ->where('payments.paid_at', '>=', $from)
                    ->where('payments.paid_at', '<', $to);
            })
            ->toBase()
            ->selectRaw('COUNT(*) AS completed_orders')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_free = 1 THEN 0 ELSE 1 END), 0) AS paid_orders')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_free = 1 THEN 1 ELSE 0 END), 0) AS free_orders')
            ->selectRaw('COALESCE(SUM(buyer_price), 0) AS sales_revenue')
            // buyer_price/cost_price are UNSIGNED: on MySQL/MariaDB a plain
            // `buyer_price - cost_price` is unsigned arithmetic and throws
            // "BIGINT UNSIGNED value is out of range" for a free order's
            // negative margin (0 - cost). Cast to SIGNED first. (sqlite has
            // no unsigned types, so only a real MySQL run shows this.)
            ->selectRaw('COALESCE(SUM(CAST(buyer_price AS SIGNED) - CAST(cost_price AS SIGNED)), 0) AS gross_margin')
            ->selectRaw('COALESCE(SUM(shipping_fee), 0) AS shipping_fees')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_free = 1 THEN cost_price ELSE 0 END), 0) AS absorbed_cost')
            ->first();

        return new DashboardKpis(
            salesRevenue: (int) $row->sales_revenue,
            grossMargin: (int) $row->gross_margin,
            shippingFees: (int) $row->shipping_fees,
            completedOrders: (int) $row->completed_orders,
            paidOrders: (int) $row->paid_orders,
            freeOrders: (int) $row->free_orders,
            absorbedCost: (int) $row->absorbed_cost,
        );
    }

    /**
     * % change from the previous period's figure, or null ("—") when there
     * is nothing to compare against (previous is null or zero). Relative to
     * |previous|, so a margin moving from negative towards positive reads
     * as a rise.
     */
    public static function percentChange(int|float|null $current, int|float|null $previous): ?float
    {
        if ($current === null || $previous === null || $previous == 0) {
            return null;
        }

        return round(($current - $previous) / abs($previous) * 100, 1);
    }
}
