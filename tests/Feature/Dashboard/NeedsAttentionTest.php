<?php

use App\Enums\RequestStatus;
use App\Livewire\Admin\BuyerMaster;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\RequestBoard;
use App\Models\BuyerProfile;
use App\Models\PartRequest;
use App\Models\User;
use App\Models\VendorResponse;
use App\Services\DashboardMetricsService;
use App\Services\DashboardQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// The admin dashboard's "Needs attention" queues: live counts + the most
// recent items, navigation only.

/**
 * @return array<string, DashboardQueue<Model>>
 */
function queues(): array
{
    return app(DashboardMetricsService::class)->needsAttention();
}

/** @return list<int> */
function queueIds(string $key): array
{
    return queues()[$key]->items->pluck('id')->all();
}

function requestAt(RequestStatus $status, array $attributes = []): PartRequest
{
    return PartRequest::factory()->create(['status' => $status, ...$attributes]);
}

// --- buyer approvals ----------------------------------------------------------------

it('queues buyers awaiting approval, and not approved or deleted ones', function () {
    $pending = BuyerProfile::factory()->pending()->create(['company_name' => 'Waiting Motors']);
    BuyerProfile::factory()->create(); // approved
    BuyerProfile::factory()->pending()->create()->user->delete(); // soft-deleted user

    expect(queues()['buyer_approvals']->count)->toBe(1)
        ->and(queueIds('buyer_approvals'))->toBe([$pending->id]);
});

// --- quotes to present -----------------------------------------------------------------

it('queues inquiries with a real quote in -- the request board\'s needs-action rule', function () {
    $withQuote = requestAt(RequestStatus::VendorInquiry);
    VendorResponse::factory()->create(['part_request_id' => $withQuote->id]);

    $noQuotesYet = requestAt(RequestStatus::VendorInquiry);
    $onlyNoStock = requestAt(RequestStatus::VendorInquiry);
    VendorResponse::factory()->noStock()->create(['part_request_id' => $onlyNoStock->id]);

    expect(queues()['quotes_to_present']->count)->toBe(1)
        ->and(queueIds('quotes_to_present'))->toBe([$withQuote->id])
        // The same set the board counts as needing action.
        ->and(PartRequest::query()->needsAdminAction()->where('status', RequestStatus::VendorInquiry)->pluck('id')->all())->toBe([$withQuote->id])
        ->and(queueIds('quotes_to_present'))->not->toContain($noQuotesYet->id);
});

// --- paid to confirm / awaiting buyer -----------------------------------------------------

it('queues paid orders to confirm, and quoted requests awaiting the buyer', function () {
    $paid = requestAt(RequestStatus::Paid);
    $quoted = requestAt(RequestStatus::Quoted);
    requestAt(RequestStatus::AwaitingPayment);  // in checkout: neither queue
    requestAt(RequestStatus::OrderedToVendor);  // already confirmed

    expect(queueIds('paid_to_confirm'))->toBe([$paid->id])
        ->and(queues()['paid_to_confirm']->count)->toBe(1)
        ->and(queueIds('awaiting_buyer'))->toBe([$quoted->id])
        ->and(queues()['awaiting_buyer']->count)->toBe(1);
});

// --- leaks, limits, order ----------------------------------------------------------------------

it('never shows a soft-deleted or closed request in any queue', function () {
    requestAt(RequestStatus::Paid)->delete();
    requestAt(RequestStatus::Quoted)->delete();
    $deletedInquiry = requestAt(RequestStatus::VendorInquiry);
    VendorResponse::factory()->create(['part_request_id' => $deletedInquiry->id]);
    $deletedInquiry->delete();

    $received = requestAt(RequestStatus::Received);
    VendorResponse::factory()->create(['part_request_id' => $received->id]);
    requestAt(RequestStatus::ProcurementFailed);

    foreach (['quotes_to_present', 'paid_to_confirm', 'awaiting_buyer'] as $key) {
        expect(queues()[$key]->count)->toBe(0, "{$key} counted a deleted/closed request")
            ->and(queues()[$key]->items)->toBeEmpty();
    }
});

it('counts every item but lists only the 3 most recent, newest first', function () {
    $requests = collect(range(1, 5))->map(fn (int $i) => requestAt(RequestStatus::Paid, ['updated_at' => now()->subHours(10 - $i)]));

    $queue = queues()['paid_to_confirm'];

    expect($queue->count)->toBe(5)
        ->and($queue->items->pluck('id')->all())->toBe($requests->reverse()->take(3)->pluck('id')->values()->all());
});

// --- the section ---------------------------------------------------------------------------

it('renders each queue with its count, View all link, and items linking to the right screen', function () {
    $buyer = BuyerProfile::factory()->pending()->create(['company_name' => 'Waiting Motors']);
    $paid = requestAt(RequestStatus::Paid, ['part_name' => 'Rear bumper']);
    $paid->buyer->update(['company_name' => 'Acme Imports']);

    $component = Livewire::actingAs(User::factory()->admin()->create())->test(Dashboard::class);
    $html = $component->html();

    $component->assertSee(__('admin.dashboard.queues.heading'))
        ->assertSeeInOrder([
            __('admin.dashboard.queues.buyer_approvals.title'),
            __('admin.dashboard.queues.quotes_to_present.title'),
            __('admin.dashboard.queues.paid_to_confirm.title'),
            __('admin.dashboard.queues.awaiting_buyer.title'),
        ])
        ->assertSee('Waiting Motors')
        ->assertSee('Rear bumper')
        ->assertSee($paid->request_code)
        ->assertSee('Acme Imports')
        ->assertSeeHtml('href="'.route('admin.buyers.show', $buyer).'"')
        ->assertSeeHtml('href="'.route('admin.requests.show', $paid).'"')
        ->assertSeeHtml('href="'.route('admin.buyers.index', ['pending' => 1]).'"')
        ->assertSeeHtml('href="'.route('admin.requests.index', ['tab' => 'order_confirmed']).'"');

    // Count badges: warm for admin actions with items, neutral when empty.
    expect($html)->toMatch('/data-queue="paid_to_confirm".*?bg-\[#ffe8d9\] text-\[#9a3412\]">1</s')
        ->and($html)->toMatch('/data-queue="awaiting_buyer".*?bg-\[#f1f3f6\] text-ink-muted">0</s');
});

it('lands each View all link on the right filter', function () {
    $admin = User::factory()->admin()->create();
    $pending = BuyerProfile::factory()->pending()->create(['company_name' => 'Waiting Motors']);
    BuyerProfile::factory()->create(['company_name' => 'Approved Co']);

    Livewire::withQueryParams(['pending' => 1])->actingAs($admin)->test(BuyerMaster::class)
        ->assertSet('pendingOnly', true)
        ->assertSee('Waiting Motors')
        ->assertDontSee('Approved Co');

    Livewire::withQueryParams(['tab' => 'quoted'])->actingAs($admin)->test(RequestBoard::class)
        ->assertSet('tab', 'quoted');
});
