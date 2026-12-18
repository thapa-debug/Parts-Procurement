<?php

use App\Enums\RequestStatus;
use App\Livewire\Admin\Dashboard;
use App\Models\PartRequest;
use App\Models\User;
use App\Services\DashboardMetricsService;
use App\Services\DashboardPipeline;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// The admin dashboard's Pipeline panel: open requests by status right now
// (independent of the KPI period), plus what closed in the last 30 days.
// "Now": 2026-11-11 10:00 JST, so the 30-day window starts 2026-10-12 10:00.

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-11 10:00:00', 'Asia/Tokyo'));
});

/**
 * @param  array<string, mixed>  $attributes
 */
function pipelineRequest(RequestStatus $status, array $attributes = []): PartRequest
{
    return PartRequest::factory()->create(['status' => $status, ...$attributes]);
}

/** Back-dates a request's updated_at (Eloquent would otherwise stamp it "now"). */
function touchedAt(PartRequest $request, string $at): void
{
    DB::table('part_requests')->where('id', $request->id)->update(['updated_at' => CarbonImmutable::parse($at, 'Asia/Tokyo')]);
}

function pipeline(): DashboardPipeline
{
    return app(DashboardMetricsService::class)->pipeline(CarbonImmutable::now());
}

// --- the counts ------------------------------------------------------------------

it('counts open requests per status, every open status present in lifecycle order', function () {
    pipelineRequest(RequestStatus::New);
    pipelineRequest(RequestStatus::New);
    pipelineRequest(RequestStatus::New);
    pipelineRequest(RequestStatus::VendorInquiry);
    pipelineRequest(RequestStatus::Paid);
    pipelineRequest(RequestStatus::Paid);
    pipelineRequest(RequestStatus::AtWarehouse);
    pipelineRequest(RequestStatus::Shipped);

    $pipeline = pipeline();

    expect($pipeline->open)->toBe([
        'new' => 3,
        'vendor_inquiry' => 1,
        'quoted' => 0,
        'awaiting_payment' => 0,
        'paid' => 2,
        'ordered_to_vendor' => 0,
        'in_transit_to_us' => 0,
        'at_warehouse' => 1,
        'shipped' => 1,
    ])
        ->and($pipeline->totalOpen())->toBe(8)
        ->and($pipeline->maxCount())->toBe(3);
});

it('never counts a received, procurement-failed or soft-deleted request as open', function () {
    pipelineRequest(RequestStatus::New);
    pipelineRequest(RequestStatus::Received, ['delivered_at' => now()]);
    pipelineRequest(RequestStatus::ProcurementFailed);
    pipelineRequest(RequestStatus::New)->delete();      // soft-deleted
    pipelineRequest(RequestStatus::Shipped)->delete();  // soft-deleted

    $pipeline = pipeline();

    expect($pipeline->open['new'])->toBe(1)
        ->and($pipeline->open['shipped'])->toBe(0)
        ->and($pipeline->totalOpen())->toBe(1)
        ->and(array_keys($pipeline->open))->not->toContain('received')
        ->and(array_keys($pipeline->open))->not->toContain('procurement_failed');
});

it('counts what closed in the last 30 days: received by delivery date, failures by last update', function () {
    // Received: inside, on the boundary, and outside the window.
    pipelineRequest(RequestStatus::Received, ['delivered_at' => '2026-11-10 15:00:00']);
    pipelineRequest(RequestStatus::Received, ['delivered_at' => '2026-10-12 10:00:00']); // exactly 30 days ago -- in
    pipelineRequest(RequestStatus::Received, ['delivered_at' => '2026-10-12 09:59:00']); // just before -- out
    // A received request from before delivered_at existed: its updated_at stands in.
    touchedAt(pipelineRequest(RequestStatus::Received, ['delivered_at' => null]), '2026-11-01 12:00:00');
    touchedAt(pipelineRequest(RequestStatus::Received, ['delivered_at' => null]), '2026-09-01 12:00:00');

    // Procurement failed: no dedicated timestamp, so updated_at.
    touchedAt(pipelineRequest(RequestStatus::ProcurementFailed), '2026-11-05 12:00:00');
    touchedAt(pipelineRequest(RequestStatus::ProcurementFailed), '2026-08-01 12:00:00');

    // Soft-deleted closed requests don't count either.
    pipelineRequest(RequestStatus::Received, ['delivered_at' => '2026-11-09 12:00:00'])->delete();

    $pipeline = pipeline();

    expect($pipeline->receivedLast30Days)->toBe(3)
        ->and($pipeline->failedLast30Days)->toBe(1);
});

it('is zero everywhere with no requests -- never a division by zero', function () {
    $pipeline = pipeline();

    expect($pipeline->totalOpen())->toBe(0)
        ->and($pipeline->maxCount())->toBe(0)
        ->and($pipeline->receivedLast30Days)->toBe(0)
        ->and($pipeline->failedLast30Days)->toBe(0);
});

// --- the panel ---------------------------------------------------------------------

it('renders the Pipeline card: labels from config, bars relative to the largest count, warm needs-action rows', function () {
    foreach (range(1, 4) as $i) {
        pipelineRequest(RequestStatus::New);
    }
    pipelineRequest(RequestStatus::VendorInquiry);
    pipelineRequest(RequestStatus::VendorInquiry);
    pipelineRequest(RequestStatus::Shipped);
    pipelineRequest(RequestStatus::Received, ['delivered_at' => now()->subDays(2)]);

    $component = Livewire::actingAs(User::factory()->admin()->create())->test(Dashboard::class);
    $html = $component->html();

    $component->assertSee(__('admin.dashboard.pipeline.heading'))
        ->assertSee('7 open requests by status, right now')
        ->assertSee(__('admin.dashboard.pipeline.board_link'))
        ->assertSeeHtml('href="'.route('admin.requests.index').'"')
        ->assertSeeInOrder([__('statuses.admin.new'), __('statuses.admin.vendor_inquiry'), __('statuses.admin.quoted'), __('statuses.admin.shipped')])
        ->assertSee('Closed in last 30 days: 1 received · 0 procurement failed');

    // Bars: new is the max (100%), vendor_inquiry half of it, quoted empty.
    expect($html)->toMatch('/data-status="new".*?width: 100%; background: #e08a00/s')
        ->and($html)->toMatch('/data-status="vendor_inquiry".*?width: 50%; background: #8b95a3/s')
        ->and($html)->toMatch('/data-status="quoted".*?width: 0%/s');

    // Warm rows for exactly new, paid and at_warehouse.
    preg_match_all('/<li[^>]*data-status="([a-z_]+)"[^>]*class="([^"]*)"/', $html, $rows, PREG_SET_ORDER);
    $warm = collect($rows)->filter(fn ($row) => str_contains($row[2], 'bg-[#fff4ea]'))->pluck(1)->values()->all();
    expect($warm)->toBe(['new', 'paid', 'at_warehouse']);
});

it('is a live snapshot -- the same whatever KPI period is selected', function () {
    pipelineRequest(RequestStatus::New);
    pipelineRequest(RequestStatus::Paid, ['created_at' => '2025-01-01 00:00:00']); // opened long before any period

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(Dashboard::class)
        ->call('selectPeriod', 'today')
        ->assertSee('2 open requests by status, right now')
        ->call('selectPeriod', 'ytd')
        ->assertSee('2 open requests by status, right now');
});

it('says so when nothing is open', function () {
    Livewire::actingAs(User::factory()->admin()->create())
        ->test(Dashboard::class)
        ->assertSee('No open requests right now')
        ->assertSee('Closed in last 30 days: 0 received · 0 procurement failed');
});
