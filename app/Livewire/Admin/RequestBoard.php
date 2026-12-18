<?php

namespace App\Livewire\Admin;

use App\Enums\RequestStatus;
use App\Models\PartRequest;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class RequestBoard extends Component
{
    use WithPagination;

    public string $search = '';

    /**
     * In the URL (?tab=quoted), so a reload keeps it and the dashboard's
     * queues can link straight to a tab. An unknown value shows every
     * request, like 'all'.
     *
     * @var 'new'|'inquiring'|'quoted'|'order_confirmed'|'shipped'|'completed'|'all'
     */
    #[Url(except: 'all')]
    public string $tab = 'all';

    /**
     * Mirrors CLAUDE.md §5's full lifecycle one stage per tab, not a
     * collapsed grouping -- only `new` is reachable yet (the vendor
     * broadcast/quote/payment workflow that populates the rest is the
     * held-back next slice), but the board is built against the full
     * lifecycle from the start rather than re-worked later.
     *
     * `order_confirmed` bundles `paid` + `ordered_to_vendor` + the vendor
     * leg (`in_transit_to_us`, `at_warehouse`) + `procurement_failed`: all
     * are "we've been paid, now arranging fulfillment, not yet shipped to
     * the buyer" from an admin's-eye view, and `procurement_failed` has
     * no JP label of its own in CLAUDE.md §5 (routes back to re-quoting
     * rather than being a distinct client-facing stage).
     *
     * @return array<string, list<RequestStatus>>
     */
    public static function tabStatuses(): array
    {
        return [
            'new' => [RequestStatus::New],
            'inquiring' => [RequestStatus::VendorInquiry],
            // Awaiting payment stays with Quoted: the buyer has started
            // checkout, but nothing is paid until the payment is confirmed.
            'quoted' => [RequestStatus::Quoted, RequestStatus::AwaitingPayment],
            'order_confirmed' => [
                RequestStatus::Paid,
                RequestStatus::OrderedToVendor,
                RequestStatus::InTransitToUs,
                RequestStatus::AtWarehouse,
                RequestStatus::ProcurementFailed,
            ],
            'shipped' => [RequestStatus::Shipped],
            'completed' => [RequestStatus::Received],
        ];
    }

    public function mount(): void
    {
        $this->authorize('viewBoard', PartRequest::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedTab(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, PartRequest>
     */
    protected function requests(): LengthAwarePaginator
    {
        $statuses = static::tabStatuses()[$this->tab] ?? null;

        return PartRequest::query()
            // Country (Buyer column) and maker (Vehicle column) for every
            // row in the same few queries -- never one per row.
            ->with(['buyer.country', 'maker'])
            // Vendor-quotes column + the needs-action rule, counted in the
            // same query for every row -- three subqueries, never N+1.
            ->withCount(PartRequest::responseCounts())
            ->when($statuses, fn ($query) => $query->whereIn('status', $statuses))
            ->when($this->search, function ($query) {
                $query->where(function ($query) {
                    $query->where('request_code', 'like', "%{$this->search}%")
                        ->orWhere('car_model', 'like', "%{$this->search}%")
                        ->orWhere('part_name', 'like', "%{$this->search}%")
                        ->orWhereHas('buyer', function ($query) {
                            $query->where('company_name', 'like', "%{$this->search}%");
                        });
                });
            })
            // "Needs your action" rows first, so that group is never split
            // across pages; newest first within each group, as before.
            ->orderByNeedsAdminAction()
            ->latest()
            ->paginate(15);
    }

    /**
     * @return array<string, int>
     */
    protected function tabCounts(): array
    {
        $counts = ['all' => PartRequest::query()->count()];

        foreach (static::tabStatuses() as $tab => $statuses) {
            $counts[$tab] = PartRequest::query()->whereIn('status', $statuses)->count();
        }

        return $counts;
    }

    public function render(): View
    {
        $requests = $this->requests();

        // The page's rows, split into the board's two groups (§3.5 of
        // heiwa-design-system.md). Grouping is within the active tab.
        [$needsAction, $waiting] = collect($requests->items())
            ->partition(fn (PartRequest $request) => $request->needsAdminAction());

        return view('livewire.admin.request-board', [
            'requests' => $requests,
            'groups' => ['needs_action' => $needsAction, 'waiting' => $waiting],
            'needsAttentionCount' => PartRequest::query()->needsAdminAction()->count(),
            'tabCounts' => $this->tabCounts(),
        ])->title(__('admin.request_board.title'))
            // Wide container for this data-dense table (layouts/app.blade.php).
            ->layoutData(['wide' => true]);
    }
}
