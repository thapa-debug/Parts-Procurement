<?php

use App\Enums\PaymentStatus;
use App\Enums\QualityRank;
use App\Enums\RequestStatus;
use App\Enums\ShippingMethod;
use App\Livewire\Buyer\RequestDetail;
use App\Models\BuyerProfile;
use App\Models\Maker;
use App\Models\PartRequest;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\VendorResponse;
use App\Notifications\PaymentConfirmedNotification;
use App\Services\ReceiptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// The buyer's downloadable payment receipt (PDF): buyer-facing figures
// only, for a real confirmed payment only, to the owning buyer or an admin
// only.

/**
 * A paid order: cost ¥45,000, margin ¥9,000 at 20%, buyer price ¥54,000,
 * DHL shipping ¥15,000, ¥69,000 paid by card on 2026-11-03.
 *
 * @return array{0: PartRequest, 1: Payment}
 */
function paidOrderForReceipt(array $requestAttributes = [], array $paymentAttributes = []): array
{
    $buyer = BuyerProfile::factory()->create(['company_name' => 'Acme Imports Ltd']);
    $vendor = VendorProfile::factory()->create(['company_name' => 'Hidden Dismantler KK', 'contact_person' => 'Taro Hidden']);

    $request = PartRequest::factory()->for($buyer, 'buyer')->create([
        'status' => RequestStatus::Paid,
        'maker_id' => Maker::query()->firstOrCreate(['name' => 'Toyota'])->id,
        'car_model' => 'Land Cruiser 80',
        'part_name' => 'Front left headlight',
        'cost_price' => 45_000,
        'applied_rate' => 20,
        'applied_min_fee' => 2_000,
        'buyer_price' => 54_000,
        'shipping_method' => ShippingMethod::Dhl,
        'shipping_fee' => 15_000,
        'shipping_recipient_name' => 'Jane Receiver',
        'shipping_address_line1' => '12 Harbour Road',
        'shipping_city' => 'Auckland',
        'shipping_postal_code' => '1010',
        'shipping_country' => 'New Zealand',
        ...$requestAttributes,
    ]);
    $response = VendorResponse::factory()->create([
        'part_request_id' => $request->id,
        'vendor_id' => $vendor->id,
        'cost_price' => 45_000,
        'quality_rank' => QualityRank::A,
        'comment' => 'Vendor-only remark about the yard',
    ]);
    $request->update(['selected_response_id' => $response->id]);

    $payment = Payment::factory()->create([
        'part_request_id' => $request->id,
        'amount' => 69_000,
        'status' => PaymentStatus::Confirmed,
        'gateway' => 'stripe',
        'paid_at' => '2026-11-03 14:25:00',
        ...$paymentAttributes,
    ]);

    return [$request->fresh(), $payment];
}

function receiptHtml(PartRequest $request): string
{
    return app(ReceiptService::class)->html($request);
}

/**
 * The receipt's visible text: its HTML minus the <style> block (whose CSS
 * has words like "margin" in it), tags stripped, entities decoded.
 */
function receiptText(PartRequest $request): string
{
    return html_entity_decode(strip_tags(preg_replace('#<style.*?</style>#s', '', receiptHtml($request))));
}

// --- downloading ----------------------------------------------------------------

it('lets the buyer download their paid order\'s receipt as a PDF', function () {
    [$request, $payment] = paidOrderForReceipt();

    $response = $this->actingAs($request->buyer->user)->get(route('buyer.requests.receipt', $request));

    $number = sprintf('HP-2026-%06d', $payment->id);
    $response->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertDownload("receipt-{$number}.pdf");
    expect(substr($response->getContent(), 0, 5))->toBe('%PDF-');
});

it('lets an admin download it too', function () {
    [$request] = paidOrderForReceipt();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.requests.receipt', $request))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('refuses another buyer, the vendor and a guest', function () {
    [$request] = paidOrderForReceipt();
    $vendorUser = User::factory()->vendor()->create();
    VendorProfile::factory()->for($vendorUser)->create();

    $this->actingAs(BuyerProfile::factory()->create()->user)->get(route('buyer.requests.receipt', $request))->assertForbidden();
    $this->actingAs($vendorUser)->get(route('buyer.requests.receipt', $request))->assertForbidden();
    $this->actingAs($vendorUser)->get(route('admin.requests.receipt', $request))->assertForbidden();
    auth()->logout();
    $this->get(route('buyer.requests.receipt', $request))->assertRedirect(route('login'));
});

it('has no receipt for a free order -- there was no payment', function () {
    [$request] = paidOrderForReceipt(
        ['is_free' => true, 'buyer_price' => 0, 'shipping_fee' => 0],
        ['amount' => 0, 'gateway' => 'waived'],
    );

    expect(app(ReceiptService::class)->payment($request))->toBeNull();
    $this->actingAs($request->buyer->user)->get(route('buyer.requests.receipt', $request))->assertNotFound();
});

it('has no receipt for an unpaid order', function (RequestStatus $status, PaymentStatus $paymentStatus) {
    [$request] = paidOrderForReceipt(['status' => $status], ['status' => $paymentStatus, 'paid_at' => null]);

    expect(app(ReceiptService::class)->payment($request))->toBeNull();
    $this->actingAs($request->buyer->user)->get(route('buyer.requests.receipt', $request))->assertNotFound();
})->with([
    'quoted, nothing paid' => [RequestStatus::Quoted, PaymentStatus::Pending],
    'checkout started, not confirmed' => [RequestStatus::AwaitingPayment, PaymentStatus::Pending],
    'card declined' => [RequestStatus::AwaitingPayment, PaymentStatus::Failed],
]);

it('keeps the receipt for the rest of the order\'s life', function (RequestStatus $status) {
    [$request] = paidOrderForReceipt(['status' => $status]);

    $this->actingAs($request->buyer->user)->get(route('buyer.requests.receipt', $request))->assertOk();
})->with([RequestStatus::OrderedToVendor, RequestStatus::AtWarehouse, RequestStatus::Shipped, RequestStatus::Received]);

// --- what is on it ----------------------------------------------------------------
// Asserted on the receipt's HTML from ReceiptService::html() -- exactly the
// document ReceiptController hands to dompdf. The PDF bytes themselves
// can't be searched for text: dompdf compresses the page streams and
// writes the embedded font's glyph ids, not the characters.

it('shows the order reference, the buyer, the items, the amount paid and the date', function () {
    [$request, $payment] = paidOrderForReceipt();

    $text = receiptText($request);

    foreach ([
        __('receipt.title'),
        sprintf('HP-2026-%06d', $payment->id),
        $request->request_code,
        'Acme Imports Ltd',
        $request->buyer->user->email,
        'Jane Receiver',
        '12 Harbour Road',
        'New Zealand',
        'Front left headlight',
        'Toyota Land Cruiser 80',
        'Grade A (Good used)',
        'Shipping (DHL Express)',
        '¥54,000',
        '¥15,000',
        '¥69,000',
        __('receipt.bill_to'),
        __('receipt.details'),
        __('receipt.payment'),
        __('receipt.subtotal'),
        __('receipt.total'),
        '2026-11-03 14:25',
        'Card (Stripe)',
        __('receipt.thank_you'),
        __('receipt.computer_generated'),
    ] as $expected) {
        expect(str_contains($text, $expected))->toBeTrue("receipt is missing [{$expected}]");
    }
});

it('never shows the vendor, the cost or the margin', function () {
    [$request] = paidOrderForReceipt();

    $text = strtolower(receiptText($request));

    // A real check, not ->not->toContain($needle, $message) (which treats
    // the message as a second needle and passes vacuously). '¥9,000' keeps
    // the yen sign: a bare '9,000' is part of the buyer's own ¥69,000.
    foreach ([
        'Hidden Dismantler KK',
        'Taro Hidden',
        'Vendor-only remark about the yard',
        '45,000',
        '¥9,000',
        '20%',
        '2,000',
        'cost',
        'margin',
        'vendor',
    ] as $forbidden) {
        expect(str_contains($text, strtolower($forbidden)))->toBeFalse("receipt shows [{$forbidden}]");
    }
});

it('omits the grade for a URL-sourced order, which has no vendor quote', function () {
    [$request] = paidOrderForReceipt(['is_url_sourced' => true]);
    $request->update(['selected_response_id' => null]);

    $text = receiptText($request->fresh());

    expect(str_contains($text, 'Grade'))->toBeFalse()
        ->and(str_contains($text, 'Front left headlight'))->toBeTrue();
});

// --- the issuer block, from admin Settings (Company / Branding) -------------------

it('reads the company name, address, registration number and contact email from Settings', function () {
    [$request] = paidOrderForReceipt();
    Setting::set('company_name', 'Heiwa Auto Co., Ltd.');
    Setting::set('company_address', "1-2-3 Minato Mirai, Nishi-ku\nYokohama 220-0012, Japan");
    Setting::set('company_registration_number', 'T1234567890123');
    Setting::set('company_contact_email', 'parts@heiwa.test');

    $text = receiptText($request);

    foreach ([
        'Heiwa Auto Co., Ltd.',
        '1-2-3 Minato Mirai, Nishi-ku',
        'Yokohama 220-0012, Japan',
        'Registration no. T1234567890123',
        'parts@heiwa.test',
    ] as $expected) {
        expect(str_contains($text, $expected))->toBeTrue("receipt is missing [{$expected}]");
    }
});

it('leaves out the registration line and falls back to the app name and portal contact when nothing is set', function () {
    [$request] = paidOrderForReceipt();

    $text = receiptText($request);

    expect(str_contains($text, 'Registration no.'))->toBeFalse('registration printed without a number')
        ->and(str_contains($text, __('app.name')))->toBeTrue('missing the fallback company name')
        ->and(str_contains($text, __('receipt.contact_portal', ['url' => config('app.url')])))->toBeTrue('missing the portal contact line');
});

it('shows the logo when one is set, and the company name in its place when not', function () {
    Storage::fake('public');
    [$request] = paidOrderForReceipt();
    Setting::set('company_name', 'Heiwa Auto Co., Ltd.');

    // No logo: no image, the name stands in as the heading.
    $html = receiptHtml($request);
    expect(str_contains($html, '<img'))->toBeFalse('an image without a logo set')
        ->and(str_contains($html, '<div class="company-name">Heiwa Auto Co., Ltd.</div>'))->toBeTrue('name not shown in place of the logo');

    // Logo set: embedded inline as a data: URI (dompdf fetches nothing).
    $png = UploadedFile::fake()->image('logo.png', 300, 80);
    Setting::set('company_logo_path', $png->store('branding', 'public'));

    $html = receiptHtml($request);
    expect(preg_match('#<img class="logo" src="data:image/png;base64,[A-Za-z0-9+/=]{20,}"#', $html))->toBe(1, 'logo not embedded')
        ->and(str_contains($html, '<div class="company-name">'))->toBeFalse('name heading shown although there is a logo');

    // A logo setting whose file has gone falls back to the name, not a broken image.
    Storage::disk('public')->delete(Setting::get('company_logo_path'));
    expect(str_contains(receiptHtml($request), '<img'))->toBeFalse('broken image for a missing logo file');
});

it('renders a real PDF with a logo of every accepted type', function (string $extension) {
    Storage::fake('public');
    [$request] = paidOrderForReceipt();
    Setting::set('company_logo_path', UploadedFile::fake()->image("logo.{$extension}", 300, 80)->store('branding', 'public'));

    $response = $this->actingAs($request->buyer->user)->get(route('buyer.requests.receipt', $request));

    $response->assertOk();
    expect(substr($response->getContent(), 0, 5))->toBe('%PDF-')
        ->and(str_contains($response->getContent(), '/Subtype /Image'))->toBeTrue('logo not embedded in the PDF');
})->with(['png', 'jpg', 'webp']);

it('lists the part and shipping as Qty 1 lines, with a subtotal and the amount paid as the total', function () {
    [$request] = paidOrderForReceipt();

    $html = receiptHtml($request);
    $text = receiptText($request);

    foreach ([__('receipt.item'), __('receipt.quantity'), __('receipt.price'), __('receipt.amount')] as $heading) {
        expect(str_contains($html, '>'.$heading.'</th>'))->toBeTrue("missing item column [{$heading}]");
    }
    expect(substr_count($html, '<td class="qty">1</td>'))->toBe(2)
        ->and(preg_match('#'.preg_quote(__('receipt.subtotal'), '#').'</td>\s*<td class="num">¥69,000</td>#', $html))->toBe(1, 'subtotal is not part + shipping')
        ->and(preg_match('#'.preg_quote(__('receipt.total'), '#').'</td>\s*<td class="num">¥69,000</td>#', $html))->toBe(1, 'total is not the amount paid')
        // Consumption tax isn't charged: no tax row.
        ->and(str_contains(strtolower($text), 'tax'))->toBeFalse('a tax row with no tax configured');
});

it('keeps the same receipt number on every download', function () {
    [$request, $payment] = paidOrderForReceipt();
    $receipts = app(ReceiptService::class);

    expect($receipts->number($payment))->toMatch('/^HP-\d{4}-\d{6}$/')
        ->and($receipts->number($payment->fresh()))->toBe($receipts->number($payment))
        ->and($receipts->payment($request)?->id)->toBe($payment->id);
});

// --- where it is offered ------------------------------------------------------------

it('offers "Download receipt (PDF)" on the buyer\'s paid order page', function () {
    [$request] = paidOrderForReceipt();

    Livewire::actingAs($request->buyer->user)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertSee(__('buyer.request_detail.download_receipt'))
        ->assertSee(route('buyer.requests.receipt', $request->id));
});

it('offers no receipt button on a free or unpaid order', function (array $requestAttributes, array $paymentAttributes) {
    [$request] = paidOrderForReceipt($requestAttributes, $paymentAttributes);

    Livewire::actingAs($request->buyer->user)
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->assertDontSee(__('buyer.request_detail.download_receipt'));
})->with([
    'free' => [['is_free' => true, 'buyer_price' => 0, 'shipping_fee' => 0], ['amount' => 0, 'gateway' => 'waived']],
    'unpaid' => [['status' => RequestStatus::Quoted], ['status' => PaymentStatus::Pending, 'paid_at' => null]],
]);

it('links the receipt from the paid payment-confirmed email, and not from the free one', function () {
    [$paid, $paidPayment] = paidOrderForReceipt();
    [$free, $freePayment] = paidOrderForReceipt(
        ['is_free' => true, 'buyer_price' => 0, 'shipping_fee' => 0],
        ['amount' => 0, 'gateway' => 'waived'],
    );

    $paidHtml = (string) (new PaymentConfirmedNotification($paidPayment))->toMail($paid->buyer->user)->render();
    $freeHtml = (string) (new PaymentConfirmedNotification($freePayment))->toMail($free->buyer->user)->render();

    expect(str_contains($paidHtml, route('buyer.requests.receipt', $paid->id)))->toBeTrue()
        ->and(str_contains($paidHtml, __('notifications.mail.payment_confirmed.receipt_link')))->toBeTrue()
        ->and(str_contains($freeHtml, '/receipt'))->toBeFalse();
});
