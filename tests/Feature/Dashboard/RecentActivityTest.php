<?php

use App\Enums\ActivityFeedType;
use App\Enums\RequestStatus;
use App\Livewire\Admin\Dashboard;
use App\Models\BuyerProfile;
use App\Models\PartRequest;
use App\Models\PresentedQuote;
use App\Models\User;
use App\Models\VendorProfile;
use App\Services\DashboardMetricsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// The admin dashboard's "Recent activity" card: the newest activity-log
// entries, mapped by ActivityFeedType to an icon tile + label + amount.

/**
 * A request whose factory-made buyer's "registered" log entry is cleared,
 * so each test sees only the entries it writes itself.
 */
function feedRequest(array $attributes = []): PartRequest
{
    $request = PartRequest::factory()->create(['part_name' => 'Rear bumper', ...$attributes]);
    $request->buyer->update(['company_name' => 'Acme Imports']);
    Activity::query()->delete();

    return $request;
}

function logOn(PartRequest $request, string $event, array $properties = [], ?DateTimeInterface $at = null): void
{
    activity()
        ->performedOn($request)
        ->event($event)
        ->withProperties($properties)
        ->createdAt($at ?? now())
        ->log('raw log text');
}

/** The rendered <li> for one feed row, by its type. */
function feedRow(string $html, string $type): string
{
    expect(preg_match('/<li[^>]*data-activity="'.$type.'".*?<\/li>/s', $html, $match))->toBe(1, "no {$type} row rendered");

    return $match[0];
}

function renderDashboard(): string
{
    return Livewire::actingAs(User::factory()->admin()->create())->test(Dashboard::class)->html();
}

// --- order and limit ---------------------------------------------------------------------

it('lists the most recent entries first, and only the N most recent', function () {
    $request = feedRequest();

    foreach (range(1, 10) as $hoursAgo) {
        logOn($request, 'submitted', ['marker' => $hoursAgo], now()->subHours($hoursAgo));
    }

    $feed = app(DashboardMetricsService::class)->recentActivity(4);

    expect($feed)->toHaveCount(4)
        ->and($feed->pluck('at')->map->toDateTimeString()->all())->toBe([
            now()->subHours(1)->toDateTimeString(),
            now()->subHours(2)->toDateTimeString(),
            now()->subHours(3)->toDateTimeString(),
            now()->subHours(4)->toDateTimeString(),
        ]);
});

it('renders at most ACTIVITY_LIMIT rows on the dashboard, newest first', function () {
    $request = feedRequest();

    logOn($request, 'shipped_to_buyer', at: now()->subMinutes(1));
    logOn($request, 'payment_confirmed', ['amount' => 61_000], now()->subMinutes(2));
    foreach (range(3, Dashboard::ACTIVITY_LIMIT + 5) as $minutesAgo) {
        logOn($request, 'submitted', at: now()->subMinutes($minutesAgo));
    }

    $html = renderDashboard();

    expect(substr_count($html, 'data-activity="'))->toBe(Dashboard::ACTIVITY_LIMIT)
        ->and(strpos($html, 'data-activity="shipped_to_buyer"'))->toBeLessThan(strpos($html, 'data-activity="payment_confirmed"'))
        ->and(strpos($html, 'data-activity="payment_confirmed"'))->toBeLessThan(strpos($html, 'data-activity="request_submitted"'));
});

// --- each mapped type --------------------------------------------------------------------

it('renders each event type with its icon tile, label, and amount', function (string $type, Closure $log, string $tone, string $icon, ?string $amount) {
    $request = feedRequest();
    $log($request);

    $row = feedRow(renderDashboard(), $type);

    expect($row)->toContain('data-tone="'.$tone.'"')
        ->and($row)->toContain('data-icon="'.$icon.'"')
        ->and($row)->toContain(e(ActivityFeedType::from($type)->label()))
        ->and($row)->not->toContain('raw log text');

    if ($amount !== null) {
        expect($row)->toMatch('/tabular-nums[^"]*">'.preg_quote($amount, '/').'</');
    } else {
        expect($row)->not->toContain('¥');
    }
})->with([
    'new request' => ['request_submitted', fn (PartRequest $r) => logOn($r, 'submitted'), 'amber', 'new', null],
    'quote presented' => ['quote_presented', function (PartRequest $r) {
        PresentedQuote::factory()->create(['part_request_id' => $r->id, 'buyer_price' => 48_000]);
    }, 'orange', 'quote', '¥48,000'],
    'free quote presented' => ['free_quote_presented', function (PartRequest $r) {
        PresentedQuote::factory()->create(['part_request_id' => $r->id, 'buyer_price' => 0, 'shipping_fee' => 0, 'is_free' => true]);
    }, 'orange', 'quote', null],
    'priced from URL' => ['url_priced', fn (PartRequest $r) => logOn($r, 'url_priced', ['cost_price' => 30_000, 'buyer_price' => 36_000]), 'orange', 'quote', '¥36,000'],
    'payment received' => ['payment_confirmed', fn (PartRequest $r) => logOn($r, 'payment_confirmed', ['amount' => 61_000]), 'green', 'pay', '¥61,000'],
    'free order confirmed' => ['free_order_confirmed', fn (PartRequest $r) => logOn($r, 'free_order_confirmed'), 'green', 'pay', null],
    'payment failed' => ['payment_failed', fn (PartRequest $r) => logOn($r, 'payment_failed', ['amount' => 52_000]), 'red', 'fail', '¥52,000'],
    'order confirmed' => ['order_confirmed', fn (PartRequest $r) => logOn($r, 'order_confirmed_to_vendor'), 'blue', 'order', null],
    'purchased from URL' => ['purchased_from_url', fn (PartRequest $r) => logOn($r, 'purchased_from_url'), 'blue', 'order', null],
    'vendor shipped' => ['vendor_shipped', fn (PartRequest $r) => logOn($r, 'vendor_shipped', ['handed_over' => false]), 'slate', 'ship', null],
    'vendor handed over' => ['vendor_handed_over', fn (PartRequest $r) => logOn($r, 'vendor_shipped', ['handed_over' => true]), 'slate', 'ship', null],
    'received at warehouse' => ['received_at_warehouse', fn (PartRequest $r) => logOn($r, 'received_at_warehouse'), 'slate', 'box', null],
    'shipped to buyer' => ['shipped_to_buyer', fn (PartRequest $r) => logOn($r, 'shipped_to_buyer'), 'teal', 'ship', null],
    'delivered' => ['delivered', fn (PartRequest $r) => logOn($r, 'delivered'), 'teal', 'check', null],
]);

it('shows a request row\'s code, part, and buyer company, linking to the request', function () {
    $request = feedRequest();
    logOn($request, 'payment_confirmed', ['amount' => 61_000]);

    $row = feedRow(renderDashboard(), 'payment_confirmed');

    expect($row)->toContain($request->request_code)
        ->and($row)->toContain('Rear bumper')
        ->and($row)->toContain('Acme Imports')
        ->and($row)->toContain('href="'.route('admin.requests.show', $request).'"');
});

it('shows buyer registrations and approvals, linking to the buyer', function () {
    $buyer = BuyerProfile::factory()->pending()->create(['company_name' => 'Waiting Motors']);
    $buyer->update(['approved_at' => now()->addMinute()]);

    $html = renderDashboard();

    foreach (['buyer_registered', 'buyer_approved'] as $type) {
        $row = feedRow($html, $type);

        expect($row)->toContain('data-tone="grey"')
            ->and($row)->toContain('data-icon="user"')
            ->and($row)->toContain('Waiting Motors')
            ->and($row)->toContain('href="'.route('admin.buyers.show', $buyer).'"');
    }
});

// --- what stays out ----------------------------------------------------------------------

it('never shows a vendor cost -- only what the buyer paid or was quoted', function () {
    logOn(feedRequest(), 'url_priced', ['cost_price' => 30_000, 'buyer_price' => 36_000]);

    $row = feedRow(renderDashboard(), 'url_priced');

    expect(str_contains($row, '30,000'))->toBeFalse()
        ->and(str_contains($row, '36,000'))->toBeTrue();
});

it('leaves out unmapped entries and entries about a deleted request or buyer', function () {
    // Fixtures first (their factories write log entries of their own),
    // then only the entries under test.
    $request = feedRequest();
    $deleted = PartRequest::factory()->create(['status' => RequestStatus::Paid]);
    $quoteOnDeleted = PresentedQuote::factory()->create(['part_request_id' => $deleted->id]);
    $goneBuyer = BuyerProfile::factory()->pending()->create();
    $vendor = VendorProfile::factory()->create();
    Activity::query()->delete();

    activity()->performedOn($vendor)->event('created')->log('created'); // a subject the feed doesn't map
    activity()->performedOn($request)->log('Buyer cancelled checkout to start over'); // no event name
    logOn($request, 'cancelled_somehow'); // an event the feed doesn't map
    logOn($deleted, 'payment_confirmed', ['amount' => 10_000]);
    activity()->performedOn($quoteOnDeleted)->event('created')->log('created');
    activity()->performedOn($goneBuyer)->event('created')->log('created');
    logOn($request, 'submitted', at: now()->subDay());

    $deleted->delete();
    $goneBuyer->user->delete();

    $feed = app(DashboardMetricsService::class)->recentActivity();

    expect(Activity::query()->count())->toBe(7)
        ->and($feed)->toHaveCount(1)
        ->and($feed->first()->type)->toBe(ActivityFeedType::RequestSubmitted)
        ->and($feed->first()->request->id)->toBe($request->id);
});

it('shows an empty state with no activity', function () {
    Livewire::actingAs(User::factory()->admin()->create())->test(Dashboard::class)
        ->assertSee(__('admin.dashboard.activity.heading'))
        ->assertSee(__('admin.dashboard.activity.empty'));
});
