<?php

use App\Actions\PresentQuoteAction;
use App\Enums\DeliveryMethod;
use App\Enums\LeadTime;
use App\Enums\PaymentStatus;
use App\Enums\QualityRank;
use App\Enums\RequestStatus;
use App\Enums\ShippingMethod;
use App\Livewire\Admin\RequestDetail;
use App\Models\CompanyAddress;
use App\Models\PartRequest;
use App\Models\Payment;
use App\Models\PresentedQuote;
use App\Models\Setting;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\VendorResponse;
use App\Notifications\QuotePresentedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// --- authorization -----------------------------------------------------

it('does not let a buyer or vendor mount the request detail component', function () {
    $buyer = User::factory()->buyer()->create();
    $vendor = User::factory()->vendor()->create();
    $request = PartRequest::factory()->create();

    Livewire::actingAs($buyer)->test(RequestDetail::class, ['partRequest' => $request])->assertForbidden();
    Livewire::actingAs($vendor)->test(RequestDetail::class, ['partRequest' => $request])->assertForbidden();
});

it('lets an admin mount the request detail component', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create();

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee($request->request_code)
        ->assertSee($request->part_name);
});

// --- vendor selection ----------------------------------------------------

it('offers only active vendors as selectable, excluding suspended ones', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create();
    $active = VendorProfile::factory()->create(['company_name' => 'Active Co']);
    $suspended = VendorProfile::factory()->suspended()->create(['company_name' => 'Suspended Co']);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee('Active Co')
        ->assertDontSee('Suspended Co');
});

it('defaults every active vendor as selected', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create();
    $vendorA = VendorProfile::factory()->create();
    $vendorB = VendorProfile::factory()->create();
    VendorProfile::factory()->suspended()->create();

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSet('selectedVendorIds', fn ($ids) => in_array($vendorA->id, $ids) && in_array($vendorB->id, $ids) && count($ids) === 2);
});

it('re-selects every active vendor via the select-all action', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create();
    $vendorA = VendorProfile::factory()->create();
    $vendorB = VendorProfile::factory()->create();

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->set('selectedVendorIds', [$vendorA->id])
        ->call('selectAllVendors')
        ->assertSet('selectedVendorIds', fn ($ids) => count($ids) === 2 && in_array($vendorB->id, $ids));
});

it('shows a helpful message instead of an empty checkbox list when there are no active vendors', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create();
    VendorProfile::factory()->suspended()->create();

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('admin.request_detail.no_active_vendors'));
});

// --- sending the inquiry -------------------------------------------------

it('sends the inquiry, transitions the request, and shows a confirmation', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::New]);
    $vendorA = VendorProfile::factory()->create();
    $vendorB = VendorProfile::factory()->create();

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->call('sendInquiry')
        ->assertSet('sentToCount', 2)
        ->assertSee(__('admin.request_detail.sent_confirmation', ['count' => 2]))
        ->assertDispatched('toast', message: __('admin.request_detail.sent_confirmation', ['count' => 2]), type: 'success');

    expect($request->fresh()->status)->toBe(RequestStatus::VendorInquiry)
        ->and($request->fresh()->vendors()->pluck('vendor_profiles.id')->sort()->values()->all())
        ->toBe(collect([$vendorA->id, $vendorB->id])->sort()->values()->all());
});

it('shows the invited-vendors list instead of the selection form once already broadcast', function () {
    $admin = User::factory()->admin()->create();
    $vendor = VendorProfile::factory()->create(['company_name' => 'Yamato Auto']);
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $request->vendors()->attach($vendor->id, ['invited_at' => now()]);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee('Yamato Auto')
        ->assertDontSee(__('admin.request_detail.send_button'));
});

it('rejects sending with no vendors selected', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::New]);
    VendorProfile::factory()->create();

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->set('selectedVendorIds', [])
        ->call('sendInquiry')
        ->assertHasErrors(['selectedVendorIds'])
        ->assertSet('sentToCount', null)
        ->assertDispatched('toast', message: __('admin.request_detail.select_at_least_one'), type: 'error');

    expect($request->fresh()->status)->toBe(RequestStatus::New);
});

// --- comparing and presenting quotes ---------------------------------------

it('shows a waiting message in the compare section until at least one vendor has responded', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('admin.request_detail.compare_section'))
        ->assertSee(__('admin.request_detail.no_vendor_responses'));
});

it('never shows the compare section before the request has been broadcast', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::New]);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertDontSee(__('admin.request_detail.compare_section'));
});

it('shows each vendor response\'s cost, computed buyer price, quality rank, lead time, and comment', function () {
    Setting::set('margin_rate', 20, 'integer');
    Setting::set('margin_min_fee', 2000, 'integer');

    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $vendor = VendorProfile::factory()->create(['company_name' => 'Yamato Auto']);
    VendorResponse::factory()->create([
        'part_request_id' => $request->id,
        'vendor_id' => $vendor->id,
        'cost_price' => 45_000,
        'quality_rank' => QualityRank::A,
        'lead_time' => LeadTime::Within1Week,
        'comment' => 'Clean, no visible damage.',
    ]);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee('Yamato Auto')
        ->assertSee('45,000')
        // max(45000 * 20%, 2000) = 9000 -> buyer_price 54000
        ->assertSee('54,000')
        // Rank letter chip + its description (the "A -- " prefix is the chip).
        ->assertSeeHtml('>A</span>')
        ->assertSee('Excellent condition')
        ->assertSee(__('enums.lead_time.within_1_week'))
        ->assertSee('Clean, no visible damage.')
        ->assertSee(__('admin.request_detail.present_checkbox_label'));
});

it('shows a no-stock badge instead of price fields, with no present checkbox, for a no-stock reply', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $vendor = VendorProfile::factory()->create();
    VendorResponse::factory()->noStock()->create([
        'part_request_id' => $request->id,
        'vendor_id' => $vendor->id,
    ]);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('admin.request_detail.no_stock_badge'))
        ->assertDontSee(__('admin.request_detail.present_checkbox_label'));
});

it('presents every checked quote in one deliberate batch action, each snapshotting its own price', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $vendorA = VendorProfile::factory()->create();
    $vendorB = VendorProfile::factory()->create();
    $responseA = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendorA->id, 'cost_price' => 30_000]);
    $responseB = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendorB->id, 'cost_price' => 50_000]);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->set('selectedResponseIdsToPresent', [$responseA->id, $responseB->id])
        ->call('presentSelectedQuotes')
        ->assertHasNoErrors()
        ->assertSet('selectedResponseIdsToPresent', [])
        ->assertSee(__('admin.request_detail.presented_badge'))
        ->assertDispatched('toast', message: __('admin.request_detail.presented_toast', ['count' => 2]), type: 'success');

    $fresh = $request->fresh();
    // Presenting alone never selects anything (client revision --
    // that's SelectQuoteAction's own, separate job).
    expect($fresh->status)->toBe(RequestStatus::Quoted)
        ->and($fresh->selected_response_id)->toBeNull()
        ->and(PresentedQuote::count())->toBe(2)
        ->and(PresentedQuote::where('vendor_response_id', $responseA->id)->value('buyer_price'))->toBe(36_000)
        ->and(PresentedQuote::where('vendor_response_id', $responseB->id)->value('buyer_price'))->toBe(60_000);
});

it('sends the buyer exactly one email and one in-app notification for a batch, listing all options without cost or vendor', function () {
    // Real send, not Notification::fake(): proves the database record and
    // the mail actually produced. Pinned like NotificationLocaleTest, since
    // CI may override phpunit.xml's mailer/queue.
    config(['mail.default' => 'array', 'queue.default' => 'sync']);

    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $buyerUser = $request->buyer->user;
    $responses = collect([[30_000, QualityRank::A], [50_000, QualityRank::S], [45_000, QualityRank::B]])
        ->map(fn (array $quote, int $i) => VendorResponse::factory()->create([
            'part_request_id' => $request->id,
            'vendor_id' => VendorProfile::factory()->create(['company_name' => "Secret Vendor {$i}"])->id,
            'cost_price' => $quote[0],
            'quality_rank' => $quote[1],
        ]));

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->set('selectedResponseIdsToPresent', $responses->pluck('id')->all())
        ->call('presentSelectedQuotes')
        ->assertHasNoErrors();

    expect(PresentedQuote::count())->toBe(3)
        ->and($buyerUser->notifications()->count())->toBe(1)
        ->and($buyerUser->notifications()->sole()->data['option_count'])->toBe(3)
        ->and($buyerUser->notifications()->sole()->data['buyer_price'])->toBe(36_000);

    $sent = Mail::mailer('array')->getSymfonyTransport()->messages()
        ->filter(fn ($message) => collect($message->getOriginalMessage()->getTo())->contains(fn ($address) => $address->getAddress() === $buyerUser->email));

    expect($sent)->toHaveCount(1);

    $html = $sent->first()->getOriginalMessage()->getHtmlBody();

    // 30,000 -> 36,000; 50,000 -> 60,000; 45,000 -> 54,000 (20%, ¥2,000 floor)
    foreach (['Option 1', 'Option 2', 'Option 3', '¥36,000', '¥60,000', '¥54,000'] as $expected) {
        expect($html)->toContain($expected);
    }

    // Margins 9,000 and 10,000 must not appear either (the 6,000 margin
    // can't be checked as a string: it's a substring of ¥36,000).
    foreach (['Secret Vendor', '30,000', '50,000', '45,000', '10,000', '9,000'] as $forbidden) {
        expect($html)->not->toContain($forbidden);
    }
});

it('still sends one notification for the presented quotes when part of a batch is refused', function () {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $already = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => VendorProfile::factory()->create()->id, 'cost_price' => 30_000]);
    $fresh = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => VendorProfile::factory()->create()->id, 'cost_price' => 50_000]);
    app(PresentQuoteAction::class)->execute($request, $already);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->set('selectedResponseIdsToPresent', [$already->id, $fresh->id])
        ->call('presentSelectedQuotes')
        ->assertDispatched('toast', message: __('admin.request_detail.presented_toast', ['count' => 1]), type: 'success');

    // One from the earlier single present, one for this batch.
    Notification::assertSentToTimes($request->buyer->user, QuotePresentedNotification::class, 2);
    expect(Notification::sent($request->buyer->user, QuotePresentedNotification::class)->last()->toArray($request->buyer->user)['option_count'])->toBe(1);
});

it('sends no notification when every quote in a batch is refused', function () {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $noStock = VendorResponse::factory()->noStock()->create(['part_request_id' => $request->id, 'vendor_id' => VendorProfile::factory()->create()->id]);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->set('selectedResponseIdsToPresent', [$noStock->id])
        ->call('presentSelectedQuotes')
        ->assertHasErrors('presentQuote');

    Notification::assertNothingSentTo($request->buyer->user);
});

// --- 無償 (free) flow (CLAUDE.md §14 Phase 4 slice 5) ---------------------

it('presents a batch as free (無償) when checked, forcing buyer_price and shipping_fee to zero', function () {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $vendorA = VendorProfile::factory()->create();
    $vendorB = VendorProfile::factory()->create();
    $responseA = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendorA->id, 'cost_price' => 30_000]);
    $responseB = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendorB->id, 'cost_price' => 50_000]);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->set('selectedResponseIdsToPresent', [$responseA->id, $responseB->id])
        ->set('presentAsFree', true)
        ->call('presentSelectedQuotes')
        ->assertHasNoErrors()
        ->assertSee(__('admin.request_detail.free_badge'));

    expect(PresentedQuote::count())->toBe(2)
        ->and(PresentedQuote::where('vendor_response_id', $responseA->id)->value('buyer_price'))->toBe(0)
        ->and(PresentedQuote::where('vendor_response_id', $responseA->id)->value('shipping_fee'))->toBe(0)
        ->and(PresentedQuote::where('vendor_response_id', $responseA->id)->value('is_free'))->toBeTrue()
        ->and(PresentedQuote::where('vendor_response_id', $responseB->id)->value('is_free'))->toBeTrue();

    // One notification for the free batch too, showing both options as Free.
    Notification::assertSentToTimes($request->buyer->user, QuotePresentedNotification::class, 1);
    expect(Notification::sent($request->buyer->user, QuotePresentedNotification::class)->sole()->toMail($request->buyer->user)->viewData['rows'])
        ->toBe([['Option 1', strtoupper($responseA->quality_rank->value), 'Free'], ['Option 2', strtoupper($responseB->quality_rank->value), 'Free']]);
});

it('shows the free quote\'s frozen ¥0 buyer price and shipping fee once presented, not the live preview', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $vendor = VendorProfile::factory()->create();
    $response = VendorResponse::factory()->create([
        'part_request_id' => $request->id,
        'vendor_id' => $vendor->id,
        'cost_price' => 45_000,
        'weight_kg' => 12,
    ]);

    app(PresentQuoteAction::class)->execute($request, $response, isFree: true);

    // The live preview would show the real computed buyer_price/shipping
    // fee (non-zero) -- this proves the actually-presented ¥0 figures win
    // once a response has been presented, not that stale preview.
    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertDontSee('54,000')
        ->assertSeeInOrder([
            __('admin.request_detail.buyer_price_column'),
            '¥0',
        ]);
});

it('keeps showing a presented quote\'s frozen buyer price after the margin rate changes, not a recomputed preview', function () {
    Setting::set('margin_rate', 20, 'integer');
    Setting::set('margin_min_fee', 2000, 'integer');

    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $vendor = VendorProfile::factory()->create();
    $response = VendorResponse::factory()->create([
        'part_request_id' => $request->id,
        'vendor_id' => $vendor->id,
        'cost_price' => 45_000,
    ]);

    // max(45000 * 20%, 2000) = 9000 -> 54,000
    app(PresentQuoteAction::class)->execute($request, $response);

    Setting::set('margin_rate', 50, 'integer');

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertSee('54,000')
        // max(45000 * 50%, 2000) = 22,500 -> 67,500, the live preview's
        // figure -- must never appear once the quote is actually presented.
        ->assertDontSee('67,500');
});

it('ignores any typed shipping-fee override when presenting as free', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $vendor = VendorProfile::factory()->create();
    $response = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendor->id, 'cost_price' => 45_000]);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->set('selectedResponseIdsToPresent', [$response->id])
        // Stale leftover values from before the admin checked "free" --
        // must never reach PresentQuoteAction as a real override.
        ->set("shippingFeeOverrides.{$response->id}", '50000')
        ->set('presentAsFree', true)
        ->call('presentSelectedQuotes')
        ->assertHasNoErrors();

    expect(PresentedQuote::where('vendor_response_id', $response->id)->value('shipping_fee'))->toBe(0)
        ->and(PresentedQuote::where('vendor_response_id', $response->id)->value('shipping_fee_overridden'))->toBeFalse();
});

it('rejects presenting when nothing is checked', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $vendor = VendorProfile::factory()->create();
    VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendor->id, 'cost_price' => 45_000]);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->call('presentSelectedQuotes')
        ->assertHasErrors(['presentQuote'])
        ->assertDispatched('toast', message: __('admin.request_detail.select_at_least_one_quote'), type: 'error');

    expect(PresentedQuote::count())->toBe(0);
});

it('distinguishes the buyer-selected quote from merely-presented ones', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $vendorA = VendorProfile::factory()->create();
    $vendorB = VendorProfile::factory()->create();
    $responseA = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendorA->id, 'cost_price' => 30_000]);
    $responseB = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendorB->id, 'cost_price' => 50_000]);

    app(PresentQuoteAction::class)->execute($request, $responseA);
    app(PresentQuoteAction::class)->execute($request->fresh(), $responseB);

    // Simulates the buyer having picked quote A (SelectQuoteAction's own
    // job -- not exercised here, just its effect on the badge).
    $request->fresh()->update(['selected_response_id' => $responseA->id, 'buyer_price' => 39_000]);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        // Both badges render at once here: quote A is presented AND the
        // buyer's pick; quote B is presented but not selected -- so
        // "Presented" must appear (for B, and also for A), while "Buyer
        // selected" appears exactly once (only for A).
        ->assertSeeInOrder([
            __('admin.request_detail.presented_badge'),
            __('admin.request_detail.buyer_selected_badge'),
        ])
        // Neither presented response shows a checkbox any more -- there is
        // no remove action of any kind, just the badges.
        ->assertDontSee(__('admin.request_detail.present_checkbox_label'));
});

it('shows a Paid badge and a distinct background on the buyer-selected quote once payment is confirmed', function () {
    $admin = User::factory()->admin()->create();
    $vendor = VendorProfile::factory()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $response = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendor->id, 'cost_price' => 45_000]);

    $presentedQuote = app(PresentQuoteAction::class)->execute($request, $response);

    $request->update([
        'status' => RequestStatus::Paid,
        'selected_response_id' => $response->id,
        'buyer_price' => $presentedQuote->buyer_price,
        'shipping_fee' => $presentedQuote->shipping_fee,
    ]);
    Payment::factory()->confirmed()->create(['part_request_id' => $request->id]);

    $component = Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertSee(__('admin.request_detail.paid_badge'))
        ->assertDontSee(__('admin.request_detail.free_confirmed_badge'))
        // The plain "will be free if chosen" tag never applies to a real,
        // non-free quote -- this is a paid-order regression check, not a
        // free-flow one.
        ->assertDontSee(__('admin.request_detail.free_badge'));

    // The paid quote's column carries the Paid (success) accent.
    expect($component->html())->toContain('border-t-success');
});

it('shows a Free -- confirmed badge instead of Paid for a confirmed 無償 order', function () {
    $admin = User::factory()->admin()->create();
    $vendor = VendorProfile::factory()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $response = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendor->id, 'cost_price' => 45_000]);

    app(PresentQuoteAction::class)->execute($request, $response, isFree: true);

    $request->update([
        'status' => RequestStatus::Paid,
        'selected_response_id' => $response->id,
        'buyer_price' => 0,
        'shipping_fee' => 0,
        'is_free' => true,
    ]);
    Payment::factory()->confirmed()->create(['part_request_id' => $request->id, 'amount' => 0, 'gateway' => 'waived']);

    $html = Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertSee(__('admin.request_detail.free_confirmed_badge'))
        // Superseded by the confirmed badge above -- never shown alongside it.
        ->assertDontSee(__('admin.request_detail.free_badge'))
        ->html();

    // Not assertDontSee('Paid') -- the request's own status pill and stepper
    // legitimately read "Paid". The per-quote badge has its own hook.
    expect($html)->not->toContain('data-quote-badge="paid"')
        ->and($html)->toContain('data-quote-badge="free_confirmed"')
        // A confirmed 無償 order opens the same payment gate: Paid's accent.
        ->and($html)->toContain('border-t-success');
});

/**
 * A presented, buyer-selected, paid quote on a request at $status, with the
 * order confirmed to that quote's vendor (as ConfirmOrderToVendorAction
 * leaves it).
 */
function confirmedOrderOnDetail(RequestStatus $status): PartRequest
{
    $vendor = VendorProfile::factory()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $response = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendor->id, 'cost_price' => 45_000]);
    $presentedQuote = app(PresentQuoteAction::class)->execute($request, $response);

    $request->update([
        'status' => $status,
        'selected_response_id' => $response->id,
        'confirmed_vendor_id' => $vendor->id,
        'buyer_price' => $presentedQuote->buyer_price,
        'shipping_fee' => $presentedQuote->shipping_fee,
    ]);
    Payment::factory()->confirmed()->create(['part_request_id' => $request->id]);

    return $request->fresh();
}

it('marks the quote the order was confirmed to with an "Order confirmed" badge', function () {
    $admin = User::factory()->admin()->create();
    $request = confirmedOrderOnDetail(RequestStatus::OrderedToVendor);

    $html = Livewire::actingAs($admin)->test(RequestDetail::class, ['partRequest' => $request])->html();

    expect(substr_count($html, 'data-quote-badge="order_confirmed"'))->toBe(1)
        ->and($html)->toContain('data-quote-badge="paid"');
});

it('does not show "Order confirmed" on a quote once procurement has failed', function () {
    $admin = User::factory()->admin()->create();
    $request = confirmedOrderOnDetail(RequestStatus::ProcurementFailed);

    $html = Livewire::actingAs($admin)->test(RequestDetail::class, ['partRequest' => $request])->html();

    expect($html)->not->toContain('data-quote-badge="order_confirmed"');
});

it('does not show "Order confirmed" before the order is confirmed', function () {
    $admin = User::factory()->admin()->create();
    $request = confirmedOrderOnDetail(RequestStatus::Paid);
    $request->update(['confirmed_vendor_id' => null]);

    $html = Livewire::actingAs($admin)->test(RequestDetail::class, ['partRequest' => $request->fresh()])->html();

    expect($html)->not->toContain('data-quote-badge="order_confirmed"');
});

it('never shows the Paid badge on a presented-but-not-selected quote, even once the request is paid', function () {
    $admin = User::factory()->admin()->create();
    $vendorA = VendorProfile::factory()->create();
    $vendorB = VendorProfile::factory()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $selectedResponse = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendorA->id, 'cost_price' => 45_000]);
    $otherResponse = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendorB->id, 'cost_price' => 30_000]);

    $presentedQuote = app(PresentQuoteAction::class)->execute($request, $selectedResponse);
    app(PresentQuoteAction::class)->execute($request->fresh(), $otherResponse);

    $request->update([
        'status' => RequestStatus::Paid,
        'selected_response_id' => $selectedResponse->id,
        'buyer_price' => $presentedQuote->buyer_price,
        'shipping_fee' => $presentedQuote->shipping_fee,
    ]);
    Payment::factory()->confirmed()->create(['part_request_id' => $request->id]);

    $html = Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->html();

    // Exactly one Paid badge -- for the selected response, not the other
    // merely-presented one that also happens to be on this paid request.
    // Counted by the badge's own hook, not the word "Paid", which the
    // status pill and stepper also use.
    expect(substr_count($html, 'data-quote-badge="paid"'))->toBe(1);
});

it('locks out presenting entirely and shows the locked help text once the request has been paid for', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $vendorA = VendorProfile::factory()->create();
    $vendorB = VendorProfile::factory()->create();
    $presentedResponse = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendorA->id, 'cost_price' => 45_000]);
    $unpresentedResponse = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendorB->id, 'cost_price' => 30_000]);

    app(PresentQuoteAction::class)->execute($request, $presentedResponse);
    $request->fresh()->update(['status' => RequestStatus::Paid]);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertSee(__('admin.request_detail.compare_locked_help'))
        ->assertSee(__('admin.request_detail.presented_badge'))
        // The never-presented response still shows its checkbox, but
        // disabled -- and the batch "Present to buyer" button is gone.
        ->assertSeeHtml('disabled')
        ->assertDontSee(__('admin.request_detail.present_selected_button'));
});

it('shows the payment summary -- amount, gateway, shipping method and address -- once paid', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create([
        'status' => RequestStatus::Paid,
        'buyer_price' => 54_000,
        'shipping_method' => ShippingMethod::Standard,
        'shipping_fee' => 8_000,
        'shipping_recipient_name' => 'Jane Doe',
        'shipping_phone' => '555-0100',
        'shipping_postal_code' => '90001',
        'shipping_country' => 'United States',
        'shipping_city' => 'Los Angeles',
        'shipping_address_line1' => '123 Main St',
    ]);
    Payment::factory()->confirmed()->create(['part_request_id' => $request->id, 'amount' => 62_000, 'gateway' => 'stub']);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertSee(__('admin.request_detail.paid_banner_heading'))
        ->assertSee('62,000')
        ->assertSee('stub')
        ->assertSee(__('enums.shipping_method.standard'))
        ->assertSee('Jane Doe')
        ->assertSee('123 Main St');
});

it('does not show a payment summary before the request has been paid', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::Quoted]);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertDontSee(__('admin.request_detail.payment_summary_section'));
});

// --- confirm order to vendor (CLAUDE.md §6.3, §14 Phase 4 slice 6) ---------

// The confirm button carrying a real `disabled` attribute -- not merely a
// `disabled:` Tailwind variant in its class list.
const CONFIRM_ORDER_BUTTON_DISABLED = '/<button[^>]*wire:click="confirmOrderToVendor"[^>]*\\sdisabled(?=[\\s>=])/s';

/**
 * A request sitting at `paid`, with its selected vendor response and a
 * payment in the given status -- Confirmed opens the §6.3 gate; Pending is
 * the Stripe window where the request reads `paid` but no webhook has
 * confirmed the charge yet.
 */
function paidRequestForConfirmation(PaymentStatus $paymentStatus = PaymentStatus::Confirmed, ?VendorProfile $vendor = null): PartRequest
{
    $request = PartRequest::factory()->create(['status' => RequestStatus::Paid]);
    $response = VendorResponse::factory()->create([
        'part_request_id' => $request->id,
        'vendor_id' => ($vendor ?? VendorProfile::factory()->create())->id,
    ]);
    $request->update(['selected_response_id' => $response->id]);
    Payment::factory()->create(['part_request_id' => $request->id, 'status' => $paymentStatus]);

    return $request->fresh();
}

it('confirms the order to the vendor with the chosen company receiving address', function () {
    $admin = User::factory()->admin()->create();
    $vendor = VendorProfile::factory()->create(['company_name' => 'Acme Dismantlers']);
    $request = paidRequestForConfirmation(vendor: $vendor);
    $address = CompanyAddress::factory()->create(['label' => 'Chiba yard']);

    $component = Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('admin.request_detail.confirm_order_section'))
        ->assertSee('Chiba yard');

    expect($component->html())->not->toMatch(CONFIRM_ORDER_BUTTON_DISABLED);

    $component
        ->set('receivingAddressId', $address->id)
        ->call('confirmOrderToVendor')
        ->assertHasNoErrors()
        ->assertDispatched('toast', type: 'success')
        ->assertSee(__('admin.request_detail.order_confirmed_section'));

    $request->refresh();

    expect($request->status)->toBe(RequestStatus::OrderedToVendor)
        ->and($request->confirmed_vendor_id)->toBe($vendor->id)
        ->and($request->receiving_address_id)->toBe($address->id)
        ->and($request->receiving_label)->toBe('Chiba yard');
});

it('shows the chosen vendor and their fixed delivery method in the confirm panel', function () {
    $admin = User::factory()->admin()->create();
    $vendor = VendorProfile::factory()->create(['company_name' => 'Acme Dismantlers', 'delivery_method' => DeliveryMethod::Carry]);
    $request = paidRequestForConfirmation(vendor: $vendor);
    CompanyAddress::factory()->create();

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSeeInOrder([__('admin.request_detail.confirm_order_section'), 'Acme Dismantlers', __('enums.delivery_method.carry')]);
});

it('requires a company receiving address to confirm the order', function () {
    $admin = User::factory()->admin()->create();
    $request = paidRequestForConfirmation();
    CompanyAddress::factory()->create();

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->call('confirmOrderToVendor')
        ->assertHasErrors(['receivingAddressId']);

    expect($request->fresh()->status)->toBe(RequestStatus::Paid);
});

it('rejects a company address id that does not exist', function () {
    $admin = User::factory()->admin()->create();
    $request = paidRequestForConfirmation();

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->set('receivingAddressId', 999_999)
        ->call('confirmOrderToVendor')
        ->assertHasErrors(['receivingAddressId']);

    expect($request->fresh()->status)->toBe(RequestStatus::Paid);
});

it('disables the confirm button while the payment is still pending, and refuses a forced call -- the §6.3 gate', function () {
    $admin = User::factory()->admin()->create();
    $request = paidRequestForConfirmation(PaymentStatus::Pending);
    $address = CompanyAddress::factory()->create();

    $component = Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('admin.request_detail.confirm_order_payment_pending'));

    expect($component->html())->toMatch(CONFIRM_ORDER_BUTTON_DISABLED);

    $component->set('receivingAddressId', $address->id)
        ->call('confirmOrderToVendor')
        ->assertDispatched('toast', type: 'error');

    expect($request->fresh()->status)->toBe(RequestStatus::Paid)
        ->and($request->fresh()->receiving_address_id)->toBeNull();
});

it('points the admin to Settings when no company receiving address exists yet', function () {
    $admin = User::factory()->admin()->create();
    $request = paidRequestForConfirmation();

    $component = Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('admin.request_detail.confirm_order_no_addresses'));

    expect($component->html())->toMatch(CONFIRM_ORDER_BUTTON_DISABLED);
});

it('never shows the confirm panel before the request is paid', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::Quoted]);
    CompanyAddress::factory()->create();

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertDontSee(__('admin.request_detail.confirm_order_section'));
});

it('shows the snapshotted receiving address once confirmed, even after the company address changes', function () {
    $admin = User::factory()->admin()->create();
    $request = paidRequestForConfirmation();
    $address = CompanyAddress::factory()->create(['label' => 'Chiba yard', 'address_line1' => '1-2-3 Chuo']);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->set('receivingAddressId', $address->id)
        ->call('confirmOrderToVendor');

    $address->update(['label' => 'Renamed yard', 'address_line1' => '9-9-9 Elsewhere']);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertSee(__('admin.request_detail.order_confirmed_section'))
        ->assertSee('Chiba yard')
        ->assertSee('1-2-3 Chuo')
        ->assertDontSee('9-9-9 Elsewhere')
        ->assertDontSee(__('admin.request_detail.confirm_order_section'));
});

// --- awaiting_payment -----------------------------------------------------------------

it('shows awaiting payment to the admin, with no paid banner and no confirm-order panel', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::AwaitingPayment]);
    Payment::factory()->create(['part_request_id' => $request->id, 'status' => PaymentStatus::Pending]);
    CompanyAddress::factory()->create();

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('statuses.admin.awaiting_payment'))
        ->assertDontSee(__('admin.request_detail.paid_banner_heading'))
        ->assertDontSee(__('admin.request_detail.confirm_order_section'));
});

it('locks presenting further quotes while the buyer is mid-checkout', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::AwaitingPayment]);
    VendorResponse::factory()->create(['part_request_id' => $request->id, 'cost_price' => 45_000, 'weight_kg' => 12]);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('admin.request_detail.compare_awaiting_payment_help'))
        ->assertDontSee(__('admin.request_detail.compare_help'))
        ->assertDontSee(__('admin.request_detail.compare_locked_help'));
});

// --- quotes received (vendor_inquiry) -------------------------------------------

it('shows the quotes-received count on a vendor_inquiry request', function () {
    $admin = User::factory()->admin()->create();
    $request = inquiryWithResponses(invited: 5, quotes: 3, noStock: 1);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee('3 / 5 quotes received')
        ->assertSee('1 no stock');
});

it('does not show the quotes-received count once the request has moved past vendor_inquiry', function () {
    $admin = User::factory()->admin()->create();
    $request = inquiryWithResponses(invited: 2, quotes: 2, noStock: 0, attributes: ['status' => RequestStatus::Quoted]);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertDontSee('quotes received');
});

// --- header + lifecycle stepper (restyle) ----------------------------------------

it('heads the page with the part name, request code, buyer, country, vehicle and VIN', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['part_name' => 'Headlight assembly (L)', 'vin' => 'NT31-215448']);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSeeInOrder([$request->request_code, 'Headlight assembly (L)', $request->buyer->company_name])
        ->assertSee($request->maker->name)
        ->assertSee('NT31-215448')
        ->assertSee(__('admin.request_detail.received_at', ['date' => $request->created_at->format('Y-m-d H:i')]));
});

it('labels a vendor_inquiry request with at least one quote "Quotes to review" -- the real status is unchanged', function () {
    $admin = User::factory()->admin()->create();
    $request = inquiryWithResponses(invited: 3, quotes: 1, noStock: 0);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('statuses.admin.quotes_to_review'))
        // Hovering the derived pill names the real status.
        ->assertSee(__('admin.request_detail.status_title', ['status' => __('statuses.admin.vendor_inquiry')]));

    expect($request->fresh()->status)->toBe(RequestStatus::VendorInquiry);
});

it('keeps the plain "Vendor inquiry" label while no real quote is in -- no-stock replies do not count', function () {
    $admin = User::factory()->admin()->create();
    $request = inquiryWithResponses(invited: 3, quotes: 0, noStock: 2);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertDontSee(__('statuses.admin.quotes_to_review'))
        ->assertSee(__('statuses.admin.vendor_inquiry'));
});

it('marks the current lifecycle stage in the stepper', function (RequestStatus $status, string $currentLabel) {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => $status]);

    $html = Livewire::actingAs($admin)->test(RequestDetail::class, ['partRequest' => $request])->html();

    expect($html)->toMatch('/aria-current="step"[\s\S]*?'.preg_quote($currentLabel, '/').'/');
})->with([
    'new' => [RequestStatus::New, 'New'],
    'awaiting payment' => [RequestStatus::AwaitingPayment, 'Awaiting payment'],
    'ordered to vendor' => [RequestStatus::OrderedToVendor, 'Order confirmed'],
]);

it('labels every stepper step with the short form of the board\'s status label', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::Paid]);

    $html = Livewire::actingAs($admin)->test(RequestDetail::class, ['partRequest' => $request])->html();

    foreach (RequestStatus::cases() as $status) {
        if ($status === RequestStatus::ProcurementFailed) {
            continue; // not a step of its own -- a caption on the order step
        }

        $short = Str::before(__(config("statuses.{$status->value}.admin_label")), ' · ');
        expect($html)->toContain('">'.e($short).'</span>');
    }

    // The full pill label stays in the header; the step shows the short form.
    expect(__('statuses.admin.paid'))->toContain(' · ')
        ->and($html)->toContain(e(__('statuses.admin.paid')));
});

it('shows procurement_failed in red on the "Order confirmed" step', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::ProcurementFailed]);

    $html = Livewire::actingAs($admin)->test(RequestDetail::class, ['partRequest' => $request])->html();

    expect($html)->toMatch('/aria-current="step"[\s\S]*?text-danger">Order confirmed[\s\S]*?Procurement failed/');
});

// --- vendor-quote columns (restyle) ----------------------------------------------

it('lays real quotes out as lettered columns and lists no-stock replies on their own line', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    foreach (['Yokohama Eco Parts', 'Chiba Auto Recycle'] as $name) {
        VendorResponse::factory()->create([
            'part_request_id' => $request->id,
            'vendor_id' => VendorProfile::factory()->create(['company_name' => $name])->id,
        ]);
    }
    VendorResponse::factory()->noStock()->create([
        'part_request_id' => $request->id,
        'vendor_id' => VendorProfile::factory()->create(['company_name' => 'Gunma Recycle Works'])->id,
    ]);

    $html = Livewire::actingAs($admin)->test(RequestDetail::class, ['partRequest' => $request])->html();

    expect(substr_count($html, 'wire:key="quote-head-'))->toBe(2)
        ->and($html)->toMatch('/>A<\/span>\s*&middot; Yokohama Eco Parts/')
        ->and($html)->toMatch('/>B<\/span>\s*&middot; Chiba Auto Recycle/')
        ->and($html)->toContain('wire:key="no-stock-')
        ->and($html)->toContain('Gunma Recycle Works');
});

it('shows the quotes-received chip with a pending count above the quote columns', function () {
    $admin = User::factory()->admin()->create();
    $request = inquiryWithResponses(invited: 6, quotes: 4, noStock: 1);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSeeInOrder([
            __('admin.request_detail.compare_section'),
            '4 / 6 quotes received',
            '1 no stock',
            __('admin.request_detail.pending_replies', ['count' => 1]),
        ]);
});

it('offers the present checkbox and shipping-override inputs only on not-yet-presented quotes', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $presented = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => VendorProfile::factory()->create()->id]);
    $open = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => VendorProfile::factory()->create()->id]);
    app(PresentQuoteAction::class)->execute($request, $presented);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertSeeHtml('value="'.$open->id.'"')
        ->assertDontSeeHtml('value="'.$presented->id.'"')
        ->assertSeeHtml('id="shipping-override-'.$open->id.'"')
        ->assertDontSeeHtml('id="shipping-override-'.$presented->id.'"');
});

it('still presents the ticked quotes from the column layout', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $response = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => VendorProfile::factory()->create()->id]);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->set('selectedResponseIdsToPresent', [(string) $response->id])
        ->call('presentSelectedQuotes')
        ->assertHasNoErrors()
        ->assertSee(__('admin.request_detail.presented_badge'));

    expect(PresentedQuote::where('vendor_response_id', $response->id)->exists())->toBeTrue();
});

// --- select-all, sidebar, bottom action bar (restyle stage 3) --------------------

/**
 * The ids the select-all checkbox toggles, read from the section's Alpine
 * data (rendered with @js, i.e. JSON.parse('...')).
 *
 * @return list<string>
 */
function presentableIdsIn(string $html): array
{
    preg_match("/presentable: JSON\.parse\('([^']*)'\)/", $html, $match);

    return json_decode(json_decode('"'.($match[1] ?? '[]').'"'), true);
}

it('select-all toggles exactly the presentable quotes -- never no-stock replies or already-presented quotes', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $openA = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => VendorProfile::factory()->create()->id]);
    $openB = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => VendorProfile::factory()->create()->id]);
    $presented = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => VendorProfile::factory()->create()->id]);
    $noStock = VendorResponse::factory()->noStock()->create(['part_request_id' => $request->id, 'vendor_id' => VendorProfile::factory()->create()->id]);
    app(PresentQuoteAction::class)->execute($request, $presented);

    $html = Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertSeeHtml('data-select-all-quotes')
        ->assertSee(__('admin.request_detail.select_all_quotes'))
        ->html();

    expect(presentableIdsIn($html))->toBe([(string) $openA->id, (string) $openB->id])
        ->not->toContain((string) $presented->id)
        ->not->toContain((string) $noStock->id);
});

it('presents every quote when all are selected (what select-all sets)', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $responses = VendorResponse::factory()->count(3)->sequence(fn () => ['vendor_id' => VendorProfile::factory()->create()->id])->create(['part_request_id' => $request->id]);

    $html = Livewire::actingAs($admin)->test(RequestDetail::class, ['partRequest' => $request])->html();
    $allIds = presentableIdsIn($html);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->set('selectedResponseIdsToPresent', $allIds)
        ->call('presentSelectedQuotes')
        ->assertHasNoErrors();

    expect(PresentedQuote::whereIn('vendor_response_id', $responses->pluck('id'))->count())->toBe(3);
});

it('hides select-all and the action bar once the quote choice is locked', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::AwaitingPayment]);
    VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => VendorProfile::factory()->create()->id]);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertDontSeeHtml('data-select-all-quotes')
        ->assertDontSee(__('admin.request_detail.present_bar_isolation_note'));
});

it('shows the bottom action bar with the isolation note and the present button', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => VendorProfile::factory()->create()->id]);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('admin.request_detail.present_bar_isolation_note'))
        ->assertSee(__('admin.request_detail.present_bar_none', ['buyer' => $request->buyer->company_name]))
        ->assertSee(__('admin.request_detail.present_selected_button'))
        ->assertSeeHtml('wire:click="presentSelectedQuotes"');
});

it('lists each invited vendor in the sidebar with its reply status', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $alpha = VendorProfile::factory()->create(['company_name' => 'Alpha Parts']);
    $beta = VendorProfile::factory()->create(['company_name' => 'Beta Parts']);
    $gamma = VendorProfile::factory()->create(['company_name' => 'Gamma Parts']);
    foreach ([$alpha, $beta, $gamma] as $vendor) {
        $request->vendors()->attach($vendor->id, ['invited_at' => now()]);
    }
    VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $alpha->id]);
    VendorResponse::factory()->noStock()->create(['part_request_id' => $request->id, 'vendor_id' => $beta->id]);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSeeInOrder([
            __('admin.request_detail.inquiry_panel_section'),
            'Alpha Parts', __('admin.request_detail.vendor_reply.quoted'),
            'Beta Parts', __('admin.request_detail.vendor_reply.no_stock'),
            'Gamma Parts', __('admin.request_detail.vendor_reply.pending'),
        ]);
});

it('shows the request info panel in the sidebar', function () {
    $admin = User::factory()->admin()->create();
    $request = PartRequest::factory()->create(['memo' => 'Xenon type with leveling motor.', 'oem_part_number' => '26060-JG00A']);

    Livewire::actingAs($admin)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSeeInOrder([
            __('admin.request_detail.request_info_section'),
            $request->buyer->company_name,
            $request->buyer->country->name,
            $request->maker->name,
            '26060-JG00A',
            'Xenon type with leveling motor.',
        ])
        ->assertDontSee(__('admin.request_detail.inquiry_panel_section'));
});
