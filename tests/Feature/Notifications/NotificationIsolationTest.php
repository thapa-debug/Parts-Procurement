<?php

use App\Actions\ApproveBuyerAction;
use App\Actions\BroadcastRequestAction;
use App\Actions\PresentQuoteAction;
use App\Actions\RegisterBuyerAction;
use App\Actions\SelectQuoteAction;
use App\Actions\SendPaymentConfirmedNotificationsAction;
use App\Actions\SubmitPartRequestAction;
use App\Actions\SubmitVendorResponseAction;
use App\Enums\PartType;
use App\Enums\QualityRank;
use App\Enums\RequestStatus;
use App\Enums\ShippingMethod;
use App\Models\BuyerProfile;
use App\Models\Country;
use App\Models\Maker;
use App\Models\PartRequest;
use App\Models\Payment;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\VendorResponse;
use App\Notifications\BuyerApprovedNotification;
use App\Notifications\BuyerRegisteredNotification;
use App\Notifications\PartRequestSubmittedNotification;
use App\Notifications\PaymentConfirmedAdminNotification;
use App\Notifications\PaymentConfirmedNotification;
use App\Notifications\QuotePresentedNotification;
use App\Notifications\QuoteSelectedNotification;
use App\Notifications\RequestBroadcastNotification;
use App\Notifications\VendorResponseSubmittedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

// CLAUDE.md §4 isolation, applied to Phase 3 Slice 2's database + mail
// channels alike: a vendor's notification must never reveal the buyer's
// identity or another vendor's data; a buyer's notification must never
// reveal vendor cost or identity. Every assertion below checks both that
// the RIGHT party got notified and that the notification's own stored
// data (toArray()) AND rendered email (toMail()) never carry the
// forbidden fields -- not just "no secret string happens to appear
// today", checked via json_encode() the same way the buyer Livewire
// wire-snapshot isolation tests do.

it('tells only the invited vendor about a broadcast, never the buyer\'s identity or another vendor', function () {
    Notification::fake();

    $buyer = BuyerProfile::factory()->create(['company_name' => 'Secret Buyer Co']);
    $request = PartRequest::factory()->for($buyer, 'buyer')->create(['status' => RequestStatus::New, 'part_name' => 'Front bumper']);
    $invited = VendorProfile::factory()->create();
    $notInvited = VendorProfile::factory()->create(['company_name' => 'Uninvited Vendor Co']);

    app(BroadcastRequestAction::class)->execute($request, [$invited->id]);

    Notification::assertSentTo($invited->user, RequestBroadcastNotification::class, function ($notification, $channels) use ($invited, $request) {
        expect($channels)->toBe(['database', 'mail']);

        $data = $notification->toArray($invited->user);

        expect($data['request_id'])->toBe($request->id)
            ->and($data['request_code'])->toBe($request->request_code)
            ->and($data['part_name'])->toBe('Front bumper')
            ->and($data['url'])->toBe(route('vendor.inbox.show', $request));

        $encoded = json_encode($data);
        expect($encoded)->not->toContain('Secret Buyer Co')
            ->and($encoded)->not->toContain('Uninvited Vendor Co');

        $mail = $notification->toMail($invited->user);
        $encodedMail = json_encode([$mail->subject, $mail->introLines, $mail->outroLines, $mail->actionText, $mail->actionUrl]);

        expect($mail->actionUrl)->toBe(route('vendor.inbox.show', $request))
            ->and($encodedMail)->toContain('Front bumper')
            ->and($encodedMail)->not->toContain('Secret Buyer Co')
            ->and($encodedMail)->not->toContain('Uninvited Vendor Co');

        return true;
    });

    Notification::assertNotSentTo($notInvited->user, RequestBroadcastNotification::class);
});

it('tells every admin, and only admins, when a vendor submits a quote', function () {
    Notification::fake();

    $adminA = User::factory()->admin()->create();
    $adminB = User::factory()->admin()->create();
    $buyer = BuyerProfile::factory()->create();
    $request = PartRequest::factory()->for($buyer, 'buyer')->create(['status' => RequestStatus::VendorInquiry]);
    $vendor = VendorProfile::factory()->create(['company_name' => 'Yamato Auto']);
    $request->vendors()->attach($vendor->id, ['invited_at' => now()]);

    $response = app(SubmitVendorResponseAction::class)->execute($request, $vendor, ['cost_price' => 45_000]);

    foreach ([$adminA, $adminB] as $admin) {
        Notification::assertSentTo($admin, VendorResponseSubmittedNotification::class, function ($notification, $channels) use ($admin, $request) {
            expect($channels)->toBe(['database', 'mail']);

            $data = $notification->toArray($admin);

            expect($data['request_id'])->toBe($request->id)
                ->and($data['vendor_company_name'])->toBe('Yamato Auto')
                ->and($data['url'])->toBe(route('admin.requests.show', $request));

            $mail = $notification->toMail($admin);
            expect($mail->actionUrl)->toBe(route('admin.requests.show', $request))
                ->and($mail->subject)->toContain('Yamato Auto');

            return true;
        });
    }

    Notification::assertNotSentTo($buyer->user, VendorResponseSubmittedNotification::class);
    Notification::assertNotSentTo($vendor->user, VendorResponseSubmittedNotification::class);
});

it('tells only the buyer about a presented quote, never the vendor\'s identity or cost', function () {
    Notification::fake();

    $buyer = BuyerProfile::factory()->create();
    $request = PartRequest::factory()->for($buyer, 'buyer')->create(['status' => RequestStatus::VendorInquiry]);
    $vendor = VendorProfile::factory()->create(['company_name' => 'Secret Vendor Co', 'contact_person' => 'Secret Contact Person']);
    $response = VendorResponse::factory()->create([
        'part_request_id' => $request->id,
        'vendor_id' => $vendor->id,
        'cost_price' => 45_000,
    ]);

    app(PresentQuoteAction::class)->execute($request, $response);

    Notification::assertSentTo($buyer->user, QuotePresentedNotification::class, function ($notification, $channels) use ($buyer, $request) {
        expect($channels)->toBe(['database', 'mail']);

        $data = $notification->toArray($buyer->user);

        expect($data['request_id'])->toBe($request->id)
            ->and($data['buyer_price'])->toBe(54_000) // max(45000 * 20%, 2000) = 9000 -> 54,000
            ->and($data['url'])->toBe(route('buyer.requests.show', $request))
            ->and($data)->not->toHaveKey('cost_price')
            ->and($data)->not->toHaveKey('vendor_id')
            ->and($data)->not->toHaveKey('vendor_response_id')
            ->and($data)->not->toHaveKey('vendor_company_name');

        $encodedData = json_encode($data);
        expect($encodedData)->not->toContain('Secret Vendor Co')
            ->and($encodedData)->not->toContain('Secret Contact Person')
            ->and($encodedData)->not->toContain('45000')
            ->and($encodedData)->not->toContain('45,000');

        // Same isolation discipline applies to the mail channel: the fully
        // rendered email (subject + every byte of HTML the buyer receives)
        // must never carry vendor identity or cost either.
        $mail = $notification->toMail($buyer->user);
        $rendered = $mail->subject.(string) $mail->render();

        expect($mail->actionUrl)->toBe(route('buyer.requests.show', $request))
            ->and($rendered)->toContain('¥54,000')
            ->and($rendered)->not->toContain('Secret Vendor Co')
            ->and($rendered)->not->toContain('Secret Contact Person')
            ->and($rendered)->not->toContain('45000')
            ->and($rendered)->not->toContain('45,000');

        return true;
    });

    Notification::assertNotSentTo($vendor->user, QuotePresentedNotification::class);
});

it('sends ONE buyer notification for a batch, listing every option by grade and buyer price only -- never cost, margin or vendor', function () {
    Notification::fake();

    $buyer = BuyerProfile::factory()->create();
    $request = PartRequest::factory()->for($buyer, 'buyer')->create(['status' => RequestStatus::VendorInquiry]);
    $vendorA = VendorProfile::factory()->create(['company_name' => 'Secret Vendor A', 'contact_person' => 'Secret Person A']);
    $vendorB = VendorProfile::factory()->create(['company_name' => 'Secret Vendor B', 'contact_person' => 'Secret Person B']);
    $responseA = VendorResponse::factory()->create([
        'part_request_id' => $request->id, 'vendor_id' => $vendorA->id, 'cost_price' => 45_000, 'quality_rank' => QualityRank::A,
    ]);
    $responseB = VendorResponse::factory()->create([
        'part_request_id' => $request->id, 'vendor_id' => $vendorB->id, 'cost_price' => 50_000, 'quality_rank' => QualityRank::S,
    ]);

    app(PresentQuoteAction::class)->executeBatch($request, [
        ['response' => $responseA, 'shipping_fee_override' => null, 'shipping_fee_override_reason' => null], // margin 9,000 -> 54,000
        ['response' => $responseB, 'shipping_fee_override' => null, 'shipping_fee_override_reason' => null], // margin 10,000 -> 60,000
    ]);

    Notification::assertSentToTimes($buyer->user, QuotePresentedNotification::class, 1);
    Notification::assertNotSentTo($vendorA->user, QuotePresentedNotification::class);
    Notification::assertNotSentTo($vendorB->user, QuotePresentedNotification::class);

    $notification = Notification::sent($buyer->user, QuotePresentedNotification::class)->sole();
    $data = $notification->toArray($buyer->user);

    expect($data['option_count'])->toBe(2)
        ->and($data['buyer_price'])->toBe(54_000)
        ->and($data)->not->toHaveKeys(['cost_price', 'vendor_id', 'vendor_response_id', 'vendor_company_name']);

    $mail = $notification->toMail($buyer->user);
    $rendered = json_encode($data).$mail->subject.(string) $mail->render();

    expect($rendered)->toContain('Option 1')
        ->and($rendered)->toContain('Option 2')
        ->and($rendered)->toContain('¥54,000')
        ->and($rendered)->toContain('¥60,000')
        ->and($rendered)->toContain(e(trans_choice('notifications.mail.quote_presented.status', 2, ['count' => 2])));

    // The grade column carries the rank letter only.
    expect($mail->viewData['rows'])->toBe([
        ['Option 1', 'A', '¥54,000'],
        ['Option 2', 'S', '¥60,000'],
    ]);

    foreach (['Secret Vendor A', 'Secret Vendor B', 'Secret Person A', 'Secret Person B', '45,000', '45000', '50,000', '50000', '9,000', '10,000'] as $forbidden) {
        expect($rendered)->not->toContain($forbidden);
    }
});

it('tells every admin, and only admins, when a buyer selects a quote', function () {
    Notification::fake();

    $adminA = User::factory()->admin()->create();
    $adminB = User::factory()->admin()->create();
    $buyer = BuyerProfile::factory()->create(['company_name' => 'Acme Imports']);
    $request = PartRequest::factory()->for($buyer, 'buyer')->create(['status' => RequestStatus::VendorInquiry]);
    $vendor = VendorProfile::factory()->create();
    $response = VendorResponse::factory()->create(['part_request_id' => $request->id, 'vendor_id' => $vendor->id, 'cost_price' => 45_000]);
    $presentedQuote = app(PresentQuoteAction::class)->execute($request, $response);

    app(SelectQuoteAction::class)->execute($request->fresh(), $presentedQuote);

    foreach ([$adminA, $adminB] as $admin) {
        Notification::assertSentTo($admin, QuoteSelectedNotification::class, function ($notification, $channels) use ($admin, $request) {
            expect($channels)->toBe(['database', 'mail']);

            $data = $notification->toArray($admin);

            expect($data['request_id'])->toBe($request->id)
                ->and($data['buyer_company_name'])->toBe('Acme Imports')
                ->and($data['buyer_price'])->toBe(54_000)
                ->and($data['url'])->toBe(route('admin.requests.show', $request));

            $mail = $notification->toMail($admin);
            expect($mail->actionUrl)->toBe(route('admin.requests.show', $request))
                ->and($mail->subject)->toContain('Acme Imports');

            return true;
        });
    }

    Notification::assertNotSentTo($buyer->user, QuoteSelectedNotification::class);
    Notification::assertNotSentTo($vendor->user, QuoteSelectedNotification::class);
});

it('tells every admin, and only admins, when a buyer registers', function () {
    Notification::fake();

    $adminA = User::factory()->admin()->create();
    $adminB = User::factory()->admin()->create();
    $country = Country::factory()->create();

    $result = app(RegisterBuyerAction::class)->execute(
        name: 'Jane Buyer',
        email: 'jane@example.com',
        password: 'password',
        companyName: 'New Buyer Co',
        countryId: $country->id,
        phone: '555-0100',
    );

    foreach ([$adminA, $adminB] as $admin) {
        Notification::assertSentTo($admin, BuyerRegisteredNotification::class, function ($notification, $channels) use ($admin, $result) {
            expect($channels)->toBe(['database', 'mail']);

            $data = $notification->toArray($admin);

            expect($data['buyer_profile_id'])->toBe($result['buyer_profile']->id)
                ->and($data['buyer_company_name'])->toBe('New Buyer Co')
                ->and($data['url'])->toBe(route('admin.buyers.show', $result['buyer_profile']));

            $mail = $notification->toMail($admin);
            expect($mail->actionUrl)->toBe(route('admin.buyers.show', $result['buyer_profile']))
                ->and($mail->subject)->toContain('New Buyer Co');

            return true;
        });
    }

    Notification::assertNotSentTo($result['user'], BuyerRegisteredNotification::class);
});

it('tells only the buyer when they are approved, with no cross-party data at all', function () {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $buyer = BuyerProfile::factory()->pending()->create();

    app(ApproveBuyerAction::class)->execute($buyer, $admin);

    Notification::assertSentTo($buyer->user, BuyerApprovedNotification::class, function ($notification, $channels) use ($buyer) {
        expect($channels)->toBe(['database', 'mail']);

        $data = $notification->toArray($buyer->user);

        expect($data)->toBe([
            'type' => 'buyer_approved',
            'url' => route('buyer.requests.index'),
        ]);

        $mail = $notification->toMail($buyer->user);
        expect($mail->actionUrl)->toBe(route('buyer.requests.index'));

        return true;
    });

    Notification::assertNotSentTo($admin, BuyerApprovedNotification::class);
});

it('tells every admin, and only admins, when a buyer submits a new request', function () {
    Notification::fake();

    $adminA = User::factory()->admin()->create();
    $adminB = User::factory()->admin()->create();
    $buyer = BuyerProfile::factory()->create(['company_name' => 'Global Parts Ltd']);
    $maker = Maker::factory()->create();

    $request = app(SubmitPartRequestAction::class)->execute(
        buyer: $buyer,
        partType: PartType::Used,
        makerId: $maker->id,
        carModel: 'Model-123',
        vin: 'JT1234567890',
        oemPartNumber: null,
        partName: 'Alternator',
        referenceUrl: null,
        memo: null,
    );

    foreach ([$adminA, $adminB] as $admin) {
        Notification::assertSentTo($admin, PartRequestSubmittedNotification::class, function ($notification, $channels) use ($admin, $request) {
            expect($channels)->toBe(['database', 'mail']);

            $data = $notification->toArray($admin);

            expect($data['request_id'])->toBe($request->id)
                ->and($data['buyer_company_name'])->toBe('Global Parts Ltd')
                ->and($data['part_name'])->toBe('Alternator')
                ->and($data['url'])->toBe(route('admin.requests.show', $request));

            $mail = $notification->toMail($admin);
            expect($mail->actionUrl)->toBe(route('admin.requests.show', $request))
                ->and($mail->subject)->toContain('Alternator');

            return true;
        });
    }

    Notification::assertNotSentTo($buyer->user, PartRequestSubmittedNotification::class);
});

// SendPaymentConfirmedNotificationsAction is the single place that fires
// both notifications below -- called from CheckoutAction (right after the
// stub gateway confirms synchronously), ConfirmStripePaymentAction (the
// webhook confirmation point), and ConfirmFreeOrderAction (無償, ¥0).
// Exercised directly here against a Payment fixture rather than through
// those three call sites, so isolation/copy is proven once, independent
// of which path reached "confirmed".

it('tells only the buyer their payment is confirmed, with their own figures and no cost, margin or vendor data', function () {
    Notification::fake();

    $buyer = BuyerProfile::factory()->create();
    $vendor = VendorProfile::factory()->create(['company_name' => 'Secret Vendor Co', 'contact_person' => 'Secret Contact Person']);
    // cost 45,000 at 20% -> margin 9,000 -> buyer price 54,000; + 8,000 shipping = 62,000 paid.
    $request = PartRequest::factory()->for($buyer, 'buyer')->create([
        'status' => RequestStatus::Paid,
        'is_free' => false,
        'confirmed_vendor_id' => $vendor->id,
        'cost_price' => 45_000,
        'applied_rate' => 20,
        'applied_min_fee' => 2_000,
        'buyer_price' => 54_000,
        'shipping_method' => ShippingMethod::Standard,
        'shipping_fee' => 8_000,
    ]);
    $payment = Payment::factory()->confirmed()->create([
        'part_request_id' => $request->id,
        'amount' => 62_000,
        'gateway' => 'stripe',
    ]);

    app(SendPaymentConfirmedNotificationsAction::class)->execute($payment);

    Notification::assertSentTo($buyer->user, PaymentConfirmedNotification::class, function ($notification, $channels) use ($buyer, $request) {
        expect($channels)->toBe(['database', 'mail']);

        $data = $notification->toArray($buyer->user);

        expect($data['type'])->toBe('payment_confirmed')
            ->and($data['request_id'])->toBe($request->id)
            ->and($data['request_code'])->toBe($request->request_code)
            ->and($data['amount'])->toBe(62_000)
            ->and($data['url'])->toBe(route('buyer.requests.show', $request));

        $encodedData = json_encode($data);
        expect($encodedData)->not->toContain('Secret Vendor Co');

        // The fully rendered email: subject + every byte of HTML.
        $mail = $notification->toMail($buyer->user);
        $rendered = $mail->subject.(string) $mail->render();

        expect($mail->actionUrl)->toBe(route('buyer.requests.show', $request))
            ->and($mail->viewData['rows'])->toBe([
                [__('notifications.payment_table.part_price'), '¥54,000'],
                [__('notifications.payment_table.shipping_with_method', ['method' => __('enums.shipping_method.standard')]), '¥8,000'],
            ])
            ->and($mail->viewData['total'])->toBe([__('notifications.payment_table.total'), '¥62,000'])
            ->and($rendered)->toContain('¥54,000')
            ->and($rendered)->toContain('¥8,000')
            ->and($rendered)->toContain('¥62,000')
            ->and($rendered)->toContain(e(__('notifications.mail.payment_confirmed.status')));

        foreach (['Secret Vendor Co', 'Secret Contact Person', '45,000', '45000', '9,000', '9000'] as $forbidden) {
            expect($rendered)->not->toContain($forbidden);
        }

        // Regression guard: every :placeholder in the lang string must
        // actually be replaced with real data, never left as a literal
        // token in the rendered subject/body.
        expect($mail->subject)->toContain($request->request_code)
            ->and($rendered)->not->toContain(':request_code')
            ->and($rendered)->not->toContain(':amount')
            ->and($rendered)->not->toContain(':method')
            ->and($rendered)->not->toContain(':buyer_company_name');

        return true;
    });

    Notification::assertNotSentTo($vendor->user, PaymentConfirmedNotification::class);
});

it('tells the buyer their free (無償) order is confirmed, distinctly worded from a real payment', function () {
    Notification::fake();

    $buyer = BuyerProfile::factory()->create();
    $request = PartRequest::factory()->for($buyer, 'buyer')->create(['status' => RequestStatus::Paid, 'is_free' => true]);
    $payment = Payment::factory()->confirmed()->create([
        'part_request_id' => $request->id,
        'amount' => 0,
        'gateway' => 'waived',
    ]);

    app(SendPaymentConfirmedNotificationsAction::class)->execute($payment);

    Notification::assertSentTo($buyer->user, PaymentConfirmedNotification::class, function ($notification, $channels) use ($buyer, $request) {
        expect($channels)->toBe(['database', 'mail']);

        $data = $notification->toArray($buyer->user);

        expect($data['type'])->toBe('payment_confirmed_free')
            ->and($data['request_id'])->toBe($request->id)
            ->and($data['amount'])->toBe(0);

        // The fully rendered email: a confirmation line, and no payment
        // amounts at all -- never an awkward ¥0 table.
        $mail = $notification->toMail($buyer->user);
        $mailText = $mail->subject.(string) $mail->render();

        expect($mailText)->toContain('無償')
            ->and($mailText)->toContain('no payment was required')
            ->and($mailText)->toContain(e(__('notifications.mail.payment_confirmed_free.status')))
            ->and($mail->viewData['rows'])->toBe([])
            ->and($mailText)->not->toContain('¥')
            ->and($mailText)->not->toContain(e(__('notifications.payment_table.total')))
            ->and($mailText)->not->toContain('class="table"');

        // Regression guard: every :placeholder in the lang string must
        // actually be replaced with real data, never left as a literal
        // token in the rendered subject/body.
        expect($mailText)->toContain($request->request_code)
            ->and($mailText)->not->toContain(':request_code')
            ->and($mailText)->not->toContain(':buyer_company_name');

        return true;
    });
});

it('tells every admin, and only admins, that a payment is confirmed and the vendor-order gate is open', function () {
    Notification::fake();

    $adminA = User::factory()->admin()->create();
    $adminB = User::factory()->admin()->create();
    $buyer = BuyerProfile::factory()->create(['company_name' => 'Acme Imports']);
    $request = PartRequest::factory()->for($buyer, 'buyer')->create(['status' => RequestStatus::Paid, 'is_free' => false]);
    $vendor = VendorProfile::factory()->create();
    $payment = Payment::factory()->confirmed()->create([
        'part_request_id' => $request->id,
        'amount' => 54_000,
        'gateway' => 'stripe',
    ]);

    app(SendPaymentConfirmedNotificationsAction::class)->execute($payment);

    foreach ([$adminA, $adminB] as $admin) {
        Notification::assertSentTo($admin, PaymentConfirmedAdminNotification::class, function ($notification, $channels) use ($admin, $request) {
            expect($channels)->toBe(['database', 'mail']);

            $data = $notification->toArray($admin);

            expect($data['type'])->toBe('payment_confirmed_admin')
                ->and($data['request_id'])->toBe($request->id)
                ->and($data['buyer_company_name'])->toBe('Acme Imports')
                ->and($data['amount'])->toBe(54_000)
                ->and($data['url'])->toBe(route('admin.requests.show', $request));

            $mail = $notification->toMail($admin);
            expect($mail->actionUrl)->toBe(route('admin.requests.show', $request))
                ->and($mail->subject)->toContain('Acme Imports');

            // Regression guard: every :placeholder in the lang string must
            // actually be replaced with real data, never left as a literal
            // token in the rendered subject/body -- this exact bug shipped
            // once already (subject() dropped :request_code's replacement).
            $mailText = implode(' ', [$mail->subject, ...$mail->introLines, ...$mail->outroLines]);
            expect($mailText)->toContain($request->request_code)
                ->and($mailText)->not->toContain(':request_code')
                ->and($mailText)->not->toContain(':amount')
                ->and($mailText)->not->toContain(':buyer_company_name');

            return true;
        });
    }

    Notification::assertNotSentTo($buyer->user, PaymentConfirmedAdminNotification::class);
    Notification::assertNotSentTo($vendor->user, PaymentConfirmedAdminNotification::class);
});

it('tells admins the free-order equivalent, distinctly worded from a real payment', function () {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $buyer = BuyerProfile::factory()->create(['company_name' => 'Acme Imports']);
    $request = PartRequest::factory()->for($buyer, 'buyer')->create(['status' => RequestStatus::Paid, 'is_free' => true]);
    $payment = Payment::factory()->confirmed()->create([
        'part_request_id' => $request->id,
        'amount' => 0,
        'gateway' => 'waived',
    ]);

    app(SendPaymentConfirmedNotificationsAction::class)->execute($payment);

    Notification::assertSentTo($admin, PaymentConfirmedAdminNotification::class, function ($notification, $channels) use ($admin, $request) {
        $data = $notification->toArray($admin);

        expect($data['type'])->toBe('payment_confirmed_admin_free')
            ->and($data['buyer_company_name'])->toBe('Acme Imports');

        $mail = $notification->toMail($admin);
        $mailText = implode(' ', [$mail->subject, ...$mail->introLines, ...$mail->outroLines]);
        expect($mailText)->toContain('無償');

        // Regression guard: every :placeholder in the lang string must
        // actually be replaced with real data, never left as a literal
        // token in the rendered subject/body.
        expect($mailText)->toContain($request->request_code)
            ->and($mailText)->not->toContain(':request_code')
            ->and($mailText)->not->toContain(':buyer_company_name');

        return true;
    });
});
