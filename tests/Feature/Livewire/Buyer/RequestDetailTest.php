<?php

use App\Actions\ConfirmStripePaymentAction;
use App\Actions\PresentQuoteAction;
use App\Actions\SelectQuoteAction;
use App\Enums\LeadTime;
use App\Enums\PaymentStatus;
use App\Enums\QualityRank;
use App\Enums\RequestStatus;
use App\Enums\ShippingMethod;
use App\Livewire\Buyer\Checkout;
use App\Livewire\Buyer\RequestDetail;
use App\Models\BuyerProfile;
use App\Models\PartRequest;
use App\Models\Payment;
use App\Models\ResponsePhoto;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\VendorResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

uses(RefreshDatabase::class);

// --- authorization -----------------------------------------------------

it('does not let an admin, a vendor, or a different buyer mount another buyer\'s request', function () {
    $admin = User::factory()->admin()->create();
    $vendor = User::factory()->vendor()->create();
    $otherBuyer = User::factory()->buyer()->create();
    BuyerProfile::factory()->for($otherBuyer)->create();
    $request = PartRequest::factory()->create();

    Livewire::actingAs($admin)->test(RequestDetail::class, ['partRequest' => $request])->assertForbidden();
    Livewire::actingAs($vendor)->test(RequestDetail::class, ['partRequest' => $request])->assertForbidden();
    Livewire::actingAs($otherBuyer)->test(RequestDetail::class, ['partRequest' => $request])->assertForbidden();
});

it('lets the owning buyer mount and see their own request details', function () {
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create(['part_name' => 'Front bumper assembly']);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee($request->request_code)
        ->assertSee('Front bumper assembly');
});

// --- before a quote is presented ---------------------------------------

it('shows an awaiting-quote message before any quote has been presented', function () {
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create(['status' => RequestStatus::VendorInquiry]);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('buyer.request_detail.awaiting_quote_heading'))
        ->assertSee(__('buyer.request_detail.awaiting_quote'));
});

// --- after a quote is presented: content + isolation ------------------------

it('shows a presented quote\'s photo, quality rank, and marked-up price -- never the vendor\'s identity, cost, or comment', function () {
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();

    $vendor = VendorProfile::factory()->create([
        'company_name' => 'Secret Vendor Co',
        'contact_person' => 'Secret Contact Person',
    ]);

    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create(['status' => RequestStatus::VendorInquiry]);

    $response = VendorResponse::factory()->create([
        'part_request_id' => $request->id,
        'vendor_id' => $vendor->id,
        'cost_price' => 45_000,
        'quality_rank' => QualityRank::A,
        'comment' => 'Secret comment naming Secret Vendor Co directly.',
    ]);
    ResponsePhoto::factory()->create(['vendor_response_id' => $response->id, 'disk' => 'public']);

    app(PresentQuoteAction::class)->execute($request, $response);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertSee(__('buyer.request_detail.quote_grade', ['rank' => 'A', 'name' => __('ui.rank.a')]))
        ->assertSee('54,000')
        ->assertSee(__('buyer.request_detail.quote_price_excludes_shipping'))
        ->assertSee(__('buyer.request_detail.select_quote_button'))
        ->assertDontSee('Secret Vendor Co')
        ->assertDontSee('Secret Contact Person')
        ->assertDontSee('45,000')
        ->assertDontSee('Secret comment naming Secret Vendor Co directly.');
});

it('shows the "Selected" badge instead of a select button for the buyer\'s current pick', function () {
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create(['status' => RequestStatus::VendorInquiry]);
    $vendor = VendorProfile::factory()->create();
    $response = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendor->id, 'cost_price' => 45_000]);

    $presentedQuote = app(PresentQuoteAction::class)->execute($request, $response);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->call('selectQuote', $presentedQuote->id)
        ->assertSee(__('buyer.request_detail.quote_selected_badge'))
        ->assertDontSee(__('buyer.request_detail.select_quote_button'));

    expect($request->fresh()->selected_response_id)->toBe($response->id);
});

it('lets the buyer re-select a different presented quote at any time before paying', function () {
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create(['status' => RequestStatus::VendorInquiry]);
    $vendorA = VendorProfile::factory()->create();
    $vendorB = VendorProfile::factory()->create();
    $responseA = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendorA->id, 'cost_price' => 30_000]);
    $responseB = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendorB->id, 'cost_price' => 50_000]);

    $presentedQuoteA = app(PresentQuoteAction::class)->execute($request, $responseA);
    $presentedQuoteB = app(PresentQuoteAction::class)->execute($request->fresh(), $responseB);

    $component = Livewire::actingAs($owner)->test(RequestDetail::class, ['partRequest' => $request->fresh()]);

    $component->call('selectQuote', $presentedQuoteA->id);
    expect($request->fresh()->selected_response_id)->toBe($responseA->id);

    $component->call('selectQuote', $presentedQuoteB->id)->assertHasNoErrors();
    expect($request->fresh()->selected_response_id)->toBe($responseB->id);
});

it('shows every currently presented quote side by side', function () {
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create(['status' => RequestStatus::VendorInquiry]);
    $vendorA = VendorProfile::factory()->create();
    $vendorB = VendorProfile::factory()->create();
    $responseA = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendorA->id, 'cost_price' => 30_000]);
    $responseB = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendorB->id, 'cost_price' => 50_000]);

    app(PresentQuoteAction::class)->execute($request, $responseA);
    app(PresentQuoteAction::class)->execute($request->fresh(), $responseB);

    // max(30000*20%,2000)=6000 -> 36000; max(50000*20%,2000)=10000 -> 60000
    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertSee('36,000')
        ->assertSee('60,000');
});

// --- once paid: the selection is locked -----------------------------------

it('shows locked copy and hides the select button for other options once the request has been paid', function () {
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create(['status' => RequestStatus::VendorInquiry]);
    $vendorA = VendorProfile::factory()->create();
    $vendorB = VendorProfile::factory()->create();
    $responseA = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendorA->id, 'cost_price' => 30_000]);
    $responseB = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendorB->id, 'cost_price' => 50_000]);

    $presentedA = app(PresentQuoteAction::class)->execute($request, $responseA);
    app(PresentQuoteAction::class)->execute($request->fresh(), $responseB);

    app(SelectQuoteAction::class)->execute($request->fresh(), $presentedA);
    $request->fresh()->update(['status' => RequestStatus::Paid]);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertSee(__('buyer.request_detail.quote_locked_help'))
        ->assertDontSee(__('buyer.request_detail.quote_options_help'))
        ->assertDontSee(__('buyer.request_detail.select_quote_button'))
        ->assertSee(__('buyer.request_detail.quote_selected_badge'));
});

it('shows a prominent payment-confirmed banner and a payment summary once paid', function () {
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create([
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

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('buyer.request_detail.banner_preparing_heading'))
        ->assertSee(__('buyer.request_detail.banner_preparing_body'))
        ->assertSee('54,000')
        ->assertSee('8,000')
        ->assertSee('62,000') // total paid
        ->assertSee(__('enums.shipping_method.standard'))
        ->assertSee('Jane Doe')
        ->assertSee('123 Main St');
});

// --- "Paid" badge on the chosen quote -----------------------------------

/**
 * A buyer's request with one presented quote, selected, at $status, with
 * a payment in $paymentStatus (or none).
 *
 * @return array{0: PartRequest, 1: User}
 */
function selectedQuoteRequest(RequestStatus $status, ?PaymentStatus $paymentStatus, bool $isFree = false): array
{
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create(['status' => RequestStatus::VendorInquiry]);
    $response = VendorResponse::factory()->create([
        'part_request_id' => $request->id,
        'vendor_id' => VendorProfile::factory()->create()->id,
        'cost_price' => 45_000,
    ]);

    $presentedQuote = app(PresentQuoteAction::class)->execute($request, $response, isFree: $isFree);
    app(SelectQuoteAction::class)->execute($request->fresh(), $presentedQuote);
    $request->fresh()->update(['status' => $status]);

    if ($paymentStatus !== null) {
        Payment::factory()->create([
            'part_request_id' => $request->id,
            'amount' => $isFree ? 0 : 54_000,
            'status' => $paymentStatus,
            'paid_at' => $paymentStatus === PaymentStatus::Confirmed ? now() : null,
        ]);
    }

    return [$request->fresh(), $owner];
}

const PAID_BADGE = 'data-quote-badge="paid"';

it('shows a "Paid" badge, instead of "Selected", on the chosen quote once the payment is confirmed', function (RequestStatus $status) {
    [$request, $owner] = selectedQuoteRequest($status, PaymentStatus::Confirmed);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSeeHtml(PAID_BADGE)
        ->assertSee(__('buyer.request_detail.quote_paid_badge'))
        ->assertDontSee(__('buyer.request_detail.quote_selected_badge'))
        ->assertDontSee(__('buyer.request_detail.quote_free_confirmed_badge'));
})->with([RequestStatus::Paid, RequestStatus::OrderedToVendor, RequestStatus::Shipped, RequestStatus::Received]);

it('never shows the "Paid" badge while awaiting payment -- the choice stays "Selected"', function (?PaymentStatus $paymentStatus) {
    [$request, $owner] = selectedQuoteRequest(RequestStatus::AwaitingPayment, $paymentStatus);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertDontSeeHtml(PAID_BADGE)
        ->assertSee(__('buyer.request_detail.quote_selected_badge'));
})->with([PaymentStatus::Pending, PaymentStatus::Failed, null]);

it('never shows the "Paid" badge without a confirmed payment record, even if the status says paid', function () {
    [$request, $owner] = selectedQuoteRequest(RequestStatus::Paid, PaymentStatus::Pending);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertDontSeeHtml(PAID_BADGE)
        ->assertSee(__('buyer.request_detail.quote_selected_badge'));
});

it('does not show the "Paid" badge on a selected quote before checkout', function () {
    [$request, $owner] = selectedQuoteRequest(RequestStatus::Quoted, null);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertDontSeeHtml(PAID_BADGE)
        ->assertSee(__('buyer.request_detail.quote_selected_badge'));
});

it('shows "Confirmed -- no payment needed" on a confirmed free order\'s quote', function () {
    [$request, $owner] = selectedQuoteRequest(RequestStatus::Paid, PaymentStatus::Confirmed, isFree: true);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSeeHtml('data-quote-badge="free_confirmed"')
        ->assertSee(__('buyer.request_detail.quote_free_confirmed_badge'))
        ->assertDontSee(__('buyer.request_detail.quote_selected_badge'));
});

it('shows the "Paid" badge on a paid single-price quote too', function () {
    $owner = User::factory()->buyer()->create();
    $request = PartRequest::factory()->for(BuyerProfile::factory()->for($owner), 'buyer')->create([
        'status' => RequestStatus::Paid,
        'is_url_sourced' => true,
        'cost_price' => 45_000,
        'buyer_price' => 54_000,
    ]);
    Payment::factory()->create(['part_request_id' => $request->id, 'status' => PaymentStatus::Confirmed, 'paid_at' => now()]);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSeeHtml(PAID_BADGE)
        ->assertSee(__('buyer.request_detail.quote_paid_badge'))
        ->assertDontSee('45,000');
});

it('does not show the payment banner or summary before the request has been paid', function () {
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create(['status' => RequestStatus::Quoted]);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertDontSee(__('buyer.request_detail.banner_preparing_heading'))
        ->assertDontSee(__('buyer.request_detail.payment_summary_section'));
});

it('never sends the PartRequest\'s cost fields to the browser, even for a Livewire component with a "PartRequest $partRequest" method parameter name', function () {
    // Guards the specific discipline CONVENTIONS.md calls for on this page:
    // only ->partRequestId is kept as component state, so cost_price/
    // applied_rate/applied_min_fee/selected_response_id never enter
    // Livewire's client-side snapshot regardless of what the Blade view
    // renders. Inspect the actual wire snapshot payload, not just the
    // rendered HTML, to prove this at the transport layer.
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create([
        'status' => RequestStatus::Quoted,
        'cost_price' => 45_000,
        'buyer_price' => 54_000,
    ]);

    $component = Livewire::actingAs($owner)->test(RequestDetail::class, ['partRequest' => $request]);

    $snapshotJson = json_encode($component->snapshot);

    expect($snapshotJson)->not->toContain('cost_price')
        ->and($snapshotJson)->not->toContain('applied_rate')
        ->and($snapshotJson)->not->toContain('applied_min_fee')
        ->and($snapshotJson)->not->toContain('selected_response_id')
        ->and($snapshotJson)->not->toContain('45000')
        // partRequestId is the only PartRequest-shaped state that should
        // survive into the snapshot.
        ->and($snapshotJson)->toContain('partRequestId');
});

// --- multiple presented quotes: isolation must hold at N, not just 1 --------

it('never sends any vendor\'s cost, identity, or comment to the browser, even with multiple quotes presented at once', function () {
    // Client revision: multiple quotes may be presented at once
    // (presented_quotes, one row per option). The buyer-facing selection
    // UI itself is a later slice -- this proves the underlying data this
    // page's render() now builds (RequestDetail::presentedQuoteOptions())
    // can't leak vendor cost/identity at N=2, the same way the single-
    // quote case above proves it at N=1, before any Blade view exists to
    // display it.
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create(['status' => RequestStatus::VendorInquiry]);

    $vendorA = VendorProfile::factory()->create(['company_name' => 'Secret Vendor A', 'contact_person' => 'Secret Contact A']);
    $responseA = VendorResponse::factory()->create([
        'part_request_id' => $request->id,
        'vendor_id' => $vendorA->id,
        'cost_price' => 40_000,
        'comment' => 'Secret comment naming Vendor A directly.',
    ]);

    $vendorB = VendorProfile::factory()->create(['company_name' => 'Secret Vendor B', 'contact_person' => 'Secret Contact B']);
    $responseB = VendorResponse::factory()->create([
        'part_request_id' => $request->id,
        'vendor_id' => $vendorB->id,
        'cost_price' => 60_000,
        'comment' => 'Secret comment naming Vendor B directly.',
    ]);

    app(PresentQuoteAction::class)->execute($request, $responseA);
    app(PresentQuoteAction::class)->execute($request->fresh(), $responseB);

    $component = Livewire::actingAs($owner)->test(RequestDetail::class, ['partRequest' => $request->fresh()]);

    $snapshotJson = json_encode($component->snapshot);

    expect($snapshotJson)->not->toContain('Secret Vendor A')
        ->and($snapshotJson)->not->toContain('Secret Vendor B')
        ->and($snapshotJson)->not->toContain('Secret Contact A')
        ->and($snapshotJson)->not->toContain('Secret Contact B')
        ->and($snapshotJson)->not->toContain('naming Vendor A')
        ->and($snapshotJson)->not->toContain('naming Vendor B')
        ->and($snapshotJson)->not->toContain('40000')
        ->and($snapshotJson)->not->toContain('60000')
        ->and($snapshotJson)->not->toContain('vendor_response_id')
        ->and($snapshotJson)->not->toContain('cost_price')
        ->and($snapshotJson)->toContain('partRequestId');

    $component
        ->assertDontSee('Secret Vendor A')
        ->assertDontSee('Secret Vendor B')
        ->assertDontSee('Secret Contact A')
        ->assertDontSee('Secret Contact B')
        ->assertDontSee('naming Vendor A')
        ->assertDontSee('naming Vendor B')
        ->assertDontSee('40,000')
        ->assertDontSee('60,000');
});

// --- awaiting_payment ------------------------------------------------------------------

it('tells the buyer the payment is awaiting confirmation, never that it is paid, while awaiting_payment', function () {
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create([
        'status' => RequestStatus::AwaitingPayment,
        'buyer_price' => 54_000,
        'shipping_method' => ShippingMethod::Standard,
        'shipping_fee' => 8_000,
    ]);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('statuses.buyer.awaiting_payment'))
        ->assertSee(__('buyer.request_detail.awaiting_payment_heading'))
        ->assertSee(__('buyer.request_detail.awaiting_payment_body'))
        ->assertDontSee(__('buyer.request_detail.banner_preparing_heading'))
        ->assertDontSee(__('buyer.request_detail.payment_summary_section'))
        ->assertDontSee(__('buyer.request_detail.checkout_button'));
});

it('locks the quote choice while awaiting payment -- no select buttons', function () {
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create(['status' => RequestStatus::VendorInquiry]);
    $vendor = VendorProfile::factory()->create();
    $response = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendor->id, 'cost_price' => 45_000, 'weight_kg' => 12]);
    $other = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => VendorProfile::factory()->create()->id, 'cost_price' => 30_000, 'weight_kg' => 12]);
    $quote = app(PresentQuoteAction::class)->execute($request, $response);
    app(PresentQuoteAction::class)->execute($request->fresh(), $other);
    app(SelectQuoteAction::class)->execute($request->fresh(), $quote);
    $request->fresh()->update(['status' => RequestStatus::AwaitingPayment]);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertDontSee(__('buyer.request_detail.select_quote_button'))
        ->assertSee(__('buyer.request_detail.quote_awaiting_payment_help'));
});

// --- "Complete payment": the way back to an abandoned checkout ---------------------------

class FakeStripeHttpClientForBuyerResumeEntry implements ClientInterface
{
    /** @var list<string> */
    public array $calls = [];

    public function __construct(private readonly array $body) {}

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $this->calls[] = strtolower($method).' '.parse_url($absUrl, PHP_URL_PATH);

        return [json_encode($this->body), 200, []];
    }
}

/**
 * A buyer who picked a quote, clicked "Proceed to payment" (stripe intent
 * pi_abandoned created) and left the card form: awaiting_payment.
 *
 * @return array{0: User, 1: PartRequest}
 */
function abandonedCheckoutOnRequestPage(PaymentStatus $paymentStatus = PaymentStatus::Pending, ?string $intentId = 'pi_abandoned'): array
{
    config(['payments.gateway' => 'stripe']);
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create(['status' => RequestStatus::VendorInquiry]);
    $response = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => VendorProfile::factory()->create()->id, 'cost_price' => 45_000, 'weight_kg' => 12]);
    $quote = app(PresentQuoteAction::class)->execute($request, $response);
    app(SelectQuoteAction::class)->execute($request->fresh(), $quote);
    $request = $request->fresh();
    $request->update([
        'status' => RequestStatus::AwaitingPayment,
        'shipping_recipient_name' => 'Jane Doe',
        'shipping_address_line1' => '123 Main St',
    ]);
    Payment::factory()->create([
        'part_request_id' => $request->id,
        'amount' => $request->buyer_price + $request->shipping_fee,
        'currency' => 'JPY',
        'gateway' => 'stripe',
        'gateway_reference' => $intentId,
        'status' => $paymentStatus,
    ]);

    // Opening the page asks Stripe first (reconcile): this buyer hasn't paid.
    if ($intentId !== null) {
        fakeStripeRoutes(["get /v1/payment_intents/{$intentId}" => stripeIntent($intentId, 'requires_payment_method', $request->buyer_price + $request->shipping_fee)]);
    }

    return [$owner, $request->fresh()];
}

afterEach(function () {
    ApiRequestor::setHttpClient(null);
});

it('shows a prominent "Complete payment" entry point, linking to checkout, on an abandoned checkout', function () {
    [$owner, $request] = abandonedCheckoutOnRequestPage();
    $checkoutUrl = route('buyer.requests.checkout', $request->id);

    $html = Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('buyer.request_detail.resume_payment_heading'))
        ->assertSee(__('buyer.request_detail.resume_payment_body'))
        ->assertSee(__('buyer.request_detail.resume_payment_button'))
        ->assertDontSee(__('buyer.request_detail.awaiting_payment_heading'))
        ->html();

    // Once in the banner at the top, once where "Proceed to checkout" was.
    expect(substr_count($html, 'href="'.$checkoutUrl.'"'))->toBe(2);
});

it('also offers "Complete payment" after a declined card -- the same intent takes another card', function () {
    [$owner, $request] = abandonedCheckoutOnRequestPage(PaymentStatus::Failed);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('buyer.request_detail.resume_payment_button'));
});

it('shows no "Complete payment" when there is nothing to resume -- just the awaiting-confirmation note', function () {
    // No PaymentIntent on record (e.g. its creation failed).
    [$owner, $request] = abandonedCheckoutOnRequestPage(intentId: null);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertDontSee(__('buyer.request_detail.resume_payment_button'))
        ->assertSee(__('buyer.request_detail.awaiting_payment_heading'));
});

it('shows no "Complete payment" unless the stripe gateway is active -- matching the checkout page', function () {
    [$owner, $request] = abandonedCheckoutOnRequestPage();
    config(['payments.gateway' => 'stub']);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertDontSee(__('buyer.request_detail.resume_payment_button'));
});

it('keeps "Proceed to checkout", not "Complete payment", on a request that has not started paying', function () {
    [$owner, $request] = abandonedCheckoutOnRequestPage();
    $request->update(['status' => RequestStatus::Quoted]);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertSee(__('buyer.request_detail.checkout_button'))
        ->assertDontSee(__('buyer.request_detail.resume_payment_button'));
});

it('takes the buyer from "Complete payment" to the resume card form on the SAME intent, then to paid once the webhook confirms', function () {
    [$owner, $request] = abandonedCheckoutOnRequestPage();
    $total = $request->buyer_price + $request->shipping_fee;

    // 1. The request page shows the way back.
    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSeeHtml('href="'.route('buyer.requests.checkout', $request->id).'"');

    // 2. Following it lands on the checkout page's resume form (card form + Stripe.js).
    $this->actingAs($owner)
        ->get(route('buyer.requests.checkout', $request->id))
        ->assertOk()
        ->assertSee(__('buyer.checkout.resume_help'))
        ->assertSee('Jane Doe')
        ->assertSee(number_format($total))
        ->assertSee('js.stripe.com');

    // 3. The card form mounts on the stored intent -- only ever retrieved.
    $stripe = new FakeStripeHttpClientForBuyerResumeEntry([
        'id' => 'pi_abandoned', 'object' => 'payment_intent', 'status' => 'requires_payment_method',
        'amount' => $total, 'currency' => 'jpy', 'client_secret' => 'pi_abandoned_secret',
    ]);
    ApiRequestor::setHttpClient($stripe);

    Livewire::actingAs($owner)
        ->test(Checkout::class, ['partRequest' => $request])
        ->call('resumePayment')
        ->assertReturned(fn ($data) => $data['clientSecret'] === 'pi_abandoned_secret');

    // Reads only (the checkout page asking Stripe on open, then the resume)
    // -- never a create.
    expect($stripe->calls)->toBe(['get /v1/payment_intents/pi_abandoned', 'get /v1/payment_intents/pi_abandoned']);

    // 4. The buyer pays; Stripe's webhook confirms that one intent.
    app(ConfirmStripePaymentAction::class)->execute('pi_abandoned');

    expect($request->fresh()->status)->toBe(RequestStatus::Paid);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertSee(__('buyer.request_detail.banner_preparing_heading'))
        ->assertDontSee(__('buyer.request_detail.resume_payment_button'));
});

it('never shows another buyer the "Complete payment" entry point', function () {
    [, $request] = abandonedCheckoutOnRequestPage();
    $intruder = User::factory()->buyer()->create();
    BuyerProfile::factory()->for($intruder)->create();

    Livewire::actingAs($intruder)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertForbidden();
});

// --- the page reflects what Stripe says, never a stale "Complete payment" ------------

it('NEVER shows "Complete payment" once the buyer has paid -- even before the webhook arrives', function () {
    // Just paid: our record still says pending (webhook not here yet), but
    // Stripe says succeeded. Opening the page reconciles it.
    [$owner, $request] = abandonedCheckoutOnRequestPage();
    $total = $request->buyer_price + $request->shipping_fee;
    fakeStripeRoutes(['get /v1/payment_intents/pi_abandoned' => stripeIntent('pi_abandoned', 'succeeded', $total)]);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('buyer.request_detail.banner_preparing_heading'))
        ->assertDontSee(__('buyer.request_detail.resume_payment_button'))
        ->assertDontSee(__('buyer.request_detail.resume_payment_body'))
        ->assertDontSee(__('buyer.request_detail.awaiting_payment_heading'));

    expect($request->fresh()->status)->toBe(RequestStatus::Paid)
        ->and(Payment::where('part_request_id', $request->id)->sole()->status)->toBe(PaymentStatus::Confirmed);
});

it('shows "Payment received -- confirming" (not "Complete payment") while Stripe is still processing, then flips to confirmed', function () {
    [$owner, $request] = abandonedCheckoutOnRequestPage();
    $total = $request->buyer_price + $request->shipping_fee;
    $stripeSays = 'processing';
    fakeStripeRoutes(['get /v1/payment_intents/pi_abandoned' => function () use (&$stripeSays, $total) {
        return stripeIntent('pi_abandoned', $stripeSays, $total);
    }]);

    $component = Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('buyer.request_detail.payment_confirming_heading'))
        ->assertSeeHtml('wire:poll.10s="refreshPaymentStatus"')
        ->assertDontSee(__('buyer.request_detail.resume_payment_button'));

    // The poll asks again once Stripe has finished.
    $stripeSays = 'succeeded';
    $component->call('refreshPaymentStatus')
        ->assertSee(__('buyer.request_detail.banner_preparing_heading'))
        ->assertDontSee(__('buyer.request_detail.payment_confirming_heading'));

    expect($request->fresh()->status)->toBe(RequestStatus::Paid);
});

it('never invites the buyer to pay again when Stripe took a different amount -- shows the contact-us note', function () {
    [$owner, $request] = abandonedCheckoutOnRequestPage();
    fakeStripeRoutes(['get /v1/payment_intents/pi_abandoned' => stripeIntent('pi_abandoned', 'succeeded', 1)]);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertDontSee(__('buyer.request_detail.resume_payment_button'))
        ->assertSee(__('buyer.request_detail.awaiting_payment_heading'));

    expect($request->fresh()->status)->toBe(RequestStatus::AwaitingPayment);
});

it('does not ask Stripe at all for a request that is already paid', function () {
    [$owner, $request] = abandonedCheckoutOnRequestPage();
    app(ConfirmStripePaymentAction::class)->execute('pi_abandoned');
    $stripe = fakeStripeRoutes([]);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertSee(__('buyer.request_detail.banner_preparing_heading'))
        ->assertDontSee(__('buyer.request_detail.resume_payment_button'));

    expect($stripe->calls)->toBe([]);
});

it('shows the request status with the neutral buyer label, never admin or vendor wording', function () {
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create([
        'status' => RequestStatus::OrderedToVendor,
        'is_url_sourced' => true,
    ]);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('statuses.buyer.ordered_to_vendor'))
        ->assertDontSee(__('statuses.admin.ordered_to_vendor'))
        ->assertDontSee(__('statuses.admin_url.ordered_to_vendor'))
        ->assertDontSee(__('statuses.vendor.ordered_to_vendor'));
});

it('numbers each option card, shows its grade and weight, and summarises the pick in the checkout bar', function () {
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create(['status' => RequestStatus::VendorInquiry]);

    $first = VendorResponse::factory()->create([
        'part_request_id' => $request->id,
        'vendor_id' => VendorProfile::factory()->create()->id,
        'quality_rank' => QualityRank::A,
    ]);
    $second = VendorResponse::factory()->create([
        'part_request_id' => $request->id,
        'vendor_id' => VendorProfile::factory()->create()->id,
        'cost_price' => 45_000,
        'quality_rank' => QualityRank::B,
        'lead_time' => LeadTime::Within1Week,
        'weight_kg' => 12.5,
    ]);

    app(PresentQuoteAction::class)->execute($request, $first);
    $presented = app(PresentQuoteAction::class)->execute($request->fresh(), $second);
    app(SelectQuoteAction::class)->execute($request->fresh(), $presented);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertSee(__('buyer.request_detail.quote_option_tag', ['number' => 1]))
        ->assertSee(__('buyer.request_detail.quote_option_tag', ['number' => 2]))
        ->assertSee(__('buyer.request_detail.quote_grade', ['rank' => 'B', 'name' => __('ui.rank.b')]))
        ->assertDontSee(__('enums.lead_time.within_1_week'))
        ->assertSee('12.5 kg')
        ->assertSee(__('buyer.request_detail.selection_label'))
        ->assertSee(__('buyer.request_detail.selection_option', ['number' => 2, 'rank' => 'B']))
        ->assertSee(__('buyer.request_detail.checkout_button'))
        ->assertDontSee('45,000');
});

it('never shows the buyer a vendor\'s lead time -- not on the card, not in what the view is given', function () {
    // Lead time is the vendor-to-warehouse leg (Leg 1): internal to Heiwa,
    // and easily mistaken for the buyer's own shipping, which is chosen and
    // paid separately at checkout.
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create(['status' => RequestStatus::VendorInquiry]);

    foreach ([LeadTime::Within2Days, LeadTime::Within1Week] as $leadTime) {
        $response = VendorResponse::factory()->create([
            'part_request_id' => $request->id,
            'vendor_id' => VendorProfile::factory()->create()->id,
            'lead_time' => $leadTime,
            'weight_kg' => 6,
        ]);
        app(PresentQuoteAction::class)->execute($request->fresh(), $response);
    }

    $component = Livewire::actingAs($owner)->test(RequestDetail::class, ['partRequest' => $request->fresh()]);

    $options = $component->viewData('options');
    expect($options)->toHaveCount(2);
    foreach ($options as $option) {
        expect($option)->not->toHaveKey('lead_time')
            ->and($option)->toHaveKeys(['buyer_price', 'quality_rank', 'weight_kg', 'photos']);
    }

    $html = $component->html();
    $snapshotJson = json_encode($component->snapshot);
    foreach (LeadTime::cases() as $leadTime) {
        expect(str_contains($html, e(__('enums.lead_time.'.$leadTime->value))))->toBeFalse("rendered lead time {$leadTime->value}")
            ->and(str_contains($snapshotJson, $leadTime->value))->toBeFalse("lead time {$leadTime->value} in the snapshot");
    }
    expect(str_contains($html, 'Ready to ship'))->toBeFalse()
        ->and(str_contains($snapshotJson, 'lead_time'))->toBeFalse()
        ->and($html)->toContain('6 kg');
});

it('shows no checkout bar before the buyer has picked an option', function () {
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create(['status' => RequestStatus::VendorInquiry]);
    $response = VendorResponse::factory()->create([
        'part_request_id' => $request->id,
        'vendor_id' => VendorProfile::factory()->create()->id,
    ]);
    app(PresentQuoteAction::class)->execute($request, $response);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertSee(__('buyer.request_detail.select_quote_button'))
        ->assertDontSee(__('buyer.request_detail.selection_label'))
        ->assertDontSee(__('buyer.request_detail.checkout_button'));
});

// --- "Price excludes shipping" note --------------------------------------

it('shows the "price excludes shipping" note only while the chosen quote is still to be paid', function (RequestStatus $status, ?PaymentStatus $paymentStatus, bool $shown) {
    [$request, $owner] = selectedQuoteRequest($status, $paymentStatus);

    $component = Livewire::actingAs($owner)->test(RequestDetail::class, ['partRequest' => $request]);

    $shown
        ? $component->assertSee(__('buyer.request_detail.quote_price_excludes_shipping'))
        : $component->assertDontSee(__('buyer.request_detail.quote_price_excludes_shipping'));
})->with([
    'selected, not paid' => [RequestStatus::Quoted, null, true],
    'awaiting payment' => [RequestStatus::AwaitingPayment, PaymentStatus::Pending, true],
    'paid' => [RequestStatus::Paid, PaymentStatus::Confirmed, false],
    'shipped' => [RequestStatus::Shipped, PaymentStatus::Confirmed, false],
]);

it('never shows the "price excludes shipping" note on a free order -- before selecting or once confirmed', function () {
    $owner = User::factory()->buyer()->create();
    $ownerProfile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($ownerProfile, 'buyer')->create(['status' => RequestStatus::VendorInquiry]);
    $response = VendorResponse::factory()->create([
        'part_request_id' => $request->id,
        'vendor_id' => VendorProfile::factory()->create()->id,
    ]);
    app(PresentQuoteAction::class)->execute($request, $response, isFree: true);

    // Presented free, not selected yet.
    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request->fresh()])
        ->assertSee(__('buyer.request_detail.select_quote_button'))
        ->assertDontSee(__('buyer.request_detail.quote_price_excludes_shipping'));

    // Confirmed free order.
    [$confirmed, $confirmedOwner] = selectedQuoteRequest(RequestStatus::Paid, PaymentStatus::Confirmed, isFree: true);

    Livewire::actingAs($confirmedOwner)
        ->test(RequestDetail::class, ['partRequest' => $confirmed])
        ->assertDontSee(__('buyer.request_detail.quote_price_excludes_shipping'));
});

it('renders the weight with a single space, outside the monospace font', function () {
    [$request, $owner] = selectedQuoteRequest(RequestStatus::Quoted, null);
    VendorResponse::query()->whereKey($request->selected_response_id)->update(['weight_kg' => 6]);

    Livewire::actingAs($owner)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSeeHtml('<dd class="font-medium text-ink">6 kg</dd>');
});
