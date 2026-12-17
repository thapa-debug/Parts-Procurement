<?php

use App\Enums\RequestStatus;
use App\Livewire\Vendor\Inbox;
use App\Models\BuyerProfile;
use App\Models\PartRequest;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\VendorResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('does not let a buyer or admin mount the vendor inbox', function () {
    $buyer = User::factory()->buyer()->create();
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($buyer)->test(Inbox::class)->assertForbidden();
    Livewire::actingAs($admin)->test(Inbox::class)->assertForbidden();
});

it('lists only requests broadcast to this vendor, split into pending and responded', function () {
    $vendorUser = User::factory()->vendor()->create();
    $vendorProfile = VendorProfile::factory()->for($vendorUser)->create();

    $pendingRequest = PartRequest::factory()->create(['part_name' => 'Pending bumper']);
    $pendingRequest->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);

    $respondedRequest = PartRequest::factory()->create(['part_name' => 'Responded headlight']);
    $respondedRequest->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);
    VendorResponse::factory()->create([
        'part_request_id' => $respondedRequest->id,
        'vendor_id' => $vendorProfile->id,
    ]);

    $notInvitedRequest = PartRequest::factory()->create(['part_name' => 'Never sent to me']);

    Livewire::actingAs($vendorUser)
        ->test(Inbox::class)
        ->assertSee('Pending bumper')
        ->assertDontSee('Responded headlight')
        ->assertDontSee('Never sent to me')
        // Responded requests are under the "Replied" tab.
        ->call('selectTab', 'replied')
        ->assertSee('Responded headlight')
        ->assertDontSee('Pending bumper')
        ->assertDontSee('Never sent to me');
});

it('never shows another vendor\'s invited requests or the buyer\'s identity', function () {
    $vendorUser = User::factory()->vendor()->create();
    $vendorProfile = VendorProfile::factory()->for($vendorUser)->create();

    $otherVendorUser = User::factory()->vendor()->create();
    $otherVendorProfile = VendorProfile::factory()->for($otherVendorUser)->create();

    $buyerUser = User::factory()->buyer()->create();
    $buyerProfile = BuyerProfile::factory()->for($buyerUser)->create(['company_name' => 'Secret Buyer Co']);

    $otherVendorsRequest = PartRequest::factory()->for($buyerProfile, 'buyer')->create(['part_name' => 'Not mine']);
    $otherVendorsRequest->vendors()->attach($otherVendorProfile->id, ['invited_at' => now()]);

    $myRequest = PartRequest::factory()->for($buyerProfile, 'buyer')->create(['part_name' => 'Mine']);
    $myRequest->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);

    Livewire::actingAs($vendorUser)
        ->test(Inbox::class)
        ->assertSee('Mine')
        ->assertDontSee('Not mine')
        ->assertDontSee('Secret Buyer Co');
});

// --- confirmed orders stand out ------------------------------------------------------

it('lists a confirmed order in its own prominent section, ahead of and not under responded', function () {
    [$request, $confirmedUser] = confirmedOrderWithTwoVendors();

    Livewire::actingAs($confirmedUser)
        ->test(Inbox::class)
        ->assertSeeInOrder([
            __('vendor.inbox.confirmed_section'),
            __('vendor.inbox.confirmed_badge'),
            $request->request_code,
            __('vendor.inbox.pending_section'),
            __('vendor.inbox.responded_section'),
        ])
        // ...and not repeated under "Replied".
        ->call('selectTab', 'replied')
        ->assertSee(__('vendor.inbox.responded_empty'));
});

it('shows another invited vendor the same request as plainly responded, with no confirmed badge', function () {
    [$request, , $otherUser] = confirmedOrderWithTwoVendors();

    Livewire::actingAs($otherUser)
        ->test(Inbox::class)
        ->assertDontSee(__('vendor.inbox.confirmed_section'))
        ->assertDontSee(__('vendor.inbox.confirmed_badge'))
        ->assertDontSee($request->request_code)
        ->call('selectTab', 'replied')
        ->assertSeeInOrder([__('vendor.inbox.responded_section'), $request->request_code]);
});

it('has no confirmed section at all while nothing is confirmed', function () {
    $vendorUser = User::factory()->vendor()->create();
    $vendorProfile = VendorProfile::factory()->for($vendorUser)->create();
    $request = PartRequest::factory()->create();
    $request->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);

    Livewire::actingAs($vendorUser)
        ->test(Inbox::class)
        ->assertDontSee(__('vendor.inbox.confirmed_section'))
        ->assertSee($request->request_code);
});

it('never shows the buyer\'s identity or shipping address alongside a confirmed order', function () {
    [, $confirmedUser] = confirmedOrderWithTwoVendors();

    $html = Livewire::actingAs($confirmedUser)->test(Inbox::class)->html();

    expect($html)->not->toContain('Secret Buyer Co')
        ->and($html)->not->toContain('Buyer Recipient Person')
        ->and($html)->not->toContain('42 Buyer Street');
});

// --- layout (VendorInboxEN board) -----------------------------------------------

it('sums up the real group counts in the header line', function () {
    [, $confirmedUser] = confirmedOrderWithTwoVendors();
    $vendorProfile = $confirmedUser->vendorProfile;

    foreach (range(1, 2) as $i) {
        PartRequest::factory()->create()->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);
    }

    Livewire::actingAs($confirmedUser)
        ->test(Inbox::class)
        ->assertSee('You have 1 confirmed order and 2 inquiries waiting for a quote.');
});

it('says nothing is waiting when the inbox is empty', function () {
    $vendorUser = User::factory()->vendor()->create();
    VendorProfile::factory()->for($vendorUser)->create();

    Livewire::actingAs($vendorUser)
        ->test(Inbox::class)
        ->assertSee(__('vendor.inbox.subline_none'));
});

it('shows unanswered inquiries with "Create quote" under Awaiting reply, and answered ones with "View reply" under Replied', function () {
    $vendorUser = User::factory()->vendor()->create();
    $vendorProfile = VendorProfile::factory()->for($vendorUser)->create();

    $pending = PartRequest::factory()->create(['vin' => 'PENDING-VIN-1']);
    $pending->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);

    $answered = PartRequest::factory()->create();
    $answered->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);
    VendorResponse::factory()->create(['part_request_id' => $answered->id, 'vendor_id' => $vendorProfile->id]);

    Livewire::actingAs($vendorUser)
        ->test(Inbox::class)
        ->assertSet('tab', 'awaiting')
        ->assertSeeHtml('href="'.route('vendor.inbox.show', $pending).'"')
        ->assertDontSeeHtml('href="'.route('vendor.inbox.show', $answered).'"')
        ->assertSee('PENDING-VIN-1')
        ->assertSeeInOrder([$pending->request_code, __('vendor.inbox.create_quote_link')])
        ->assertDontSee(__('vendor.inbox.view_reply_link'))
        ->call('selectTab', 'replied')
        ->assertSeeHtml('href="'.route('vendor.inbox.show', $answered).'"')
        ->assertDontSeeHtml('href="'.route('vendor.inbox.show', $pending).'"')
        ->assertSeeInOrder([$answered->request_code, __('vendor.inbox.view_reply_link')])
        ->assertDontSee(__('vendor.inbox.create_quote_link'));
});

it('shows the isolation footnote', function () {
    $vendorUser = User::factory()->vendor()->create();
    VendorProfile::factory()->for($vendorUser)->create();

    Livewire::actingAs($vendorUser)
        ->test(Inbox::class)
        ->assertSee(__('vendor.inbox.isolation_note'));
});

it('labels the vendor portal with the green "Supplier portal" chip, and only the vendor portal', function () {
    $vendorUser = User::factory()->vendor()->create();
    VendorProfile::factory()->for($vendorUser)->create();

    $this->actingAs($vendorUser)->get(route('vendor.inbox'))
        ->assertOk()
        ->assertSee(__('app.role_chip.vendor'));

    $buyer = User::factory()->buyer()->create();
    BuyerProfile::factory()->for($buyer)->create();

    $this->actingAs($buyer)->get(route('buyer.requests.index'))
        ->assertOk()
        ->assertDontSee(__('app.role_chip.vendor'));
});

it('ignores an unknown tab and falls back to Awaiting reply', function () {
    $vendorUser = User::factory()->vendor()->create();
    VendorProfile::factory()->for($vendorUser)->create();

    Livewire::actingAs($vendorUser)
        ->test(Inbox::class)
        ->call('selectTab', 'expired')
        ->assertSet('tab', 'awaiting')
        ->set('tab', 'bogus')
        ->assertSee(__('vendor.inbox.pending_empty'));
});

it('shows the confirmed vendor a compact row with their own pay -- no address or next steps in the list, nothing about the buyer', function () {
    [$request, $confirmedUser] = confirmedOrderWithTwoVendors();
    $myCost = VendorResponse::query()->where('part_request_id', $request->id)
        ->where('vendor_id', $confirmedUser->vendorProfile->id)->value('cost_price');

    $component = Livewire::actingAs($confirmedUser)->test(Inbox::class)
        ->assertSeeInOrder([
            __('vendor.inbox.confirmed_section'),
            __('vendor.inbox.confirmed_badge'),
            $request->request_code,
            __('vendor.inbox.paid_amount', ['amount' => number_format($myCost)]),
            __('vendor.inbox.view_order_link'),
        ])
        // Where to deliver and the steps are on the request page, not here.
        ->assertDontSee('Chiba yard')
        ->assertDontSee('1-2-3 Chuo')
        ->assertDontSee(__('vendor.request_response.copy_address'))
        ->assertDontSee(__('vendor.request_response.next_step_reference', ['request_code' => $request->request_code]));

    expect($component->html())->not->toContain('Secret Buyer Co')
        ->and($component->html())->not->toContain('Buyer Recipient Person')
        ->and($component->html())->not->toContain('42 Buyer Street')
        ->and(json_encode($component->snapshot))->not->toContain('Secret Buyer Co');
});

it('never shows another invited vendor the confirmed order\'s pay', function () {
    [$request, $confirmedUser, $otherUser] = confirmedOrderWithTwoVendors();
    $winnerCost = VendorResponse::query()->where('part_request_id', $request->id)
        ->where('vendor_id', $confirmedUser->vendorProfile->id)->value('cost_price');

    $component = Livewire::actingAs($otherUser)->test(Inbox::class);

    foreach (['awaiting', 'replied'] as $tab) {
        $component->call('selectTab', $tab)
            ->assertDontSee(__('vendor.inbox.confirmed_section'))
            ->assertDontSee(number_format($winnerCost))
            ->assertDontSee('Chiba yard');
    }
});

// --- shipped orders leave "Ready to ship" (Phase 5 Leg 1) ---------------------------

it('moves a shipped order out of "Ready to ship" into the read-only shipped group', function (RequestStatus $status, string $badge) {
    [$request, $confirmedUser] = confirmedOrderWithTwoVendors();
    $request->update(['status' => $status]);
    $myCost = VendorResponse::query()->where('part_request_id', $request->id)
        ->where('vendor_id', $confirmedUser->vendorProfile->id)->value('cost_price');

    $component = Livewire::actingAs($confirmedUser)->test(Inbox::class)
        ->assertDontSee(__('vendor.inbox.confirmed_section'))
        ->assertDontSee(__('vendor.inbox.confirmed_badge'))
        ->assertSeeInOrder([
            __('vendor.inbox.shipped_section'),
            __($badge),
            $request->request_code,
            $request->part_name,
            __('vendor.inbox.view_order_link'),
        ])
        ->assertSee(route('vendor.inbox.show', $request))
        // Read-only: no pay figure, no actions.
        ->assertDontSee(__('vendor.inbox.paid_amount', ['amount' => number_format($myCost)]))
        ->assertDontSee(__('vendor.request_response.ship.form_heading'))
        // Not counted as waiting on the vendor any more.
        ->assertDontSee(trans_choice('vendor.inbox.subline_confirmed', 1));

    // ... and not repeated under Replied.
    expect($component->viewData('responded')->pluck('id')->all())->not->toContain($request->id);
})->with([
    'in transit to us' => [RequestStatus::InTransitToUs, 'statuses.vendor.in_transit_to_us'],
    'at warehouse' => [RequestStatus::AtWarehouse, 'statuses.vendor.at_warehouse'],
]);

it('keeps an order waiting on the vendor in "Ready to ship" only', function () {
    [$request, $confirmedUser] = confirmedOrderWithTwoVendors();

    Livewire::actingAs($confirmedUser)->test(Inbox::class)
        ->assertSee(__('vendor.inbox.confirmed_section'))
        ->assertSee($request->request_code)
        ->assertDontSee(__('vendor.inbox.shipped_section'));
});

it('splits several confirmed orders by status', function () {
    [$ready, $confirmedUser] = confirmedOrderWithTwoVendors();
    $vendorProfile = $confirmedUser->vendorProfile;
    $shipped = PartRequest::factory()->create([
        'status' => RequestStatus::InTransitToUs,
        'confirmed_vendor_id' => $vendorProfile->id,
    ]);
    $shipped->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);
    VendorResponse::factory()->create(['part_request_id' => $shipped->id, 'vendor_id' => $vendorProfile->id]);

    $component = Livewire::actingAs($confirmedUser)->test(Inbox::class);

    expect($component->viewData('confirmed')->pluck('id')->all())->toBe([$ready->id])
        ->and($component->viewData('shipped')->pluck('id')->all())->toBe([$shipped->id])
        ->and($component->viewData('responded')->pluck('id')->all())->toBe([]);
});

it('never shows another invited vendor the shipped group or the order\'s status', function () {
    [$request, , $otherUser] = confirmedOrderWithTwoVendors();
    $request->update(['status' => RequestStatus::InTransitToUs]);

    $component = Livewire::actingAs($otherUser)->test(Inbox::class)
        ->assertDontSee(__('vendor.inbox.shipped_section'))
        ->assertDontSee(__('statuses.vendor.in_transit_to_us'));

    $row = $component->viewData('responded')->firstWhere('id', $request->id);
    expect($row->getAttribute('my_order_status'))->toBeNull()
        ->and($row->getAttributes())->not->toHaveKey('status')
        ->and($row->getAttributes())->not->toHaveKey('confirmed_vendor_id');
});

it('never shows the buyer alongside a shipped order', function () {
    [$request, $confirmedUser] = confirmedOrderWithTwoVendors();
    $request->update(['status' => RequestStatus::InTransitToUs]);

    $component = Livewire::actingAs($confirmedUser)->test(Inbox::class);
    $out = $component->html().json_encode($component->snapshot);

    foreach (['Secret Buyer Co', 'Buyer Recipient Person', '42 Buyer Street'] as $secret) {
        expect($out)->not->toContain($secret);
    }
    expect($component->viewData('shipped')->first()->getAttributes())->not->toHaveKey('buyer_id');
});
