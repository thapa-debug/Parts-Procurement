<?php

use App\Actions\ConfirmStripePaymentAction;
use App\Enums\PaymentStatus;
use App\Enums\RequestStatus;
use App\Models\BuyerProfile;
use App\Models\PartRequest;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentConfirmedAdminNotification;
use App\Notifications\PaymentConfirmedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

it('marks a pending stripe payment confirmed', function () {
    $payment = Payment::factory()->create([
        'gateway' => 'stripe',
        'gateway_reference' => 'pi_test_123',
        'status' => PaymentStatus::Pending,
    ]);

    app(ConfirmStripePaymentAction::class)->execute('pi_test_123');

    $payment->refresh();

    expect($payment->status)->toBe(PaymentStatus::Confirmed)
        ->and($payment->paid_at)->not->toBeNull();
});

it('is idempotent -- running it twice for the same PaymentIntent does not error or change paid_at again', function () {
    $payment = Payment::factory()->create([
        'gateway' => 'stripe',
        'gateway_reference' => 'pi_test_456',
        'status' => PaymentStatus::Pending,
    ]);

    app(ConfirmStripePaymentAction::class)->execute('pi_test_456');
    $firstPaidAt = $payment->refresh()->paid_at;

    // Simulates Stripe redelivering the same webhook event.
    app(ConfirmStripePaymentAction::class)->execute('pi_test_456');

    expect($payment->refresh()->status)->toBe(PaymentStatus::Confirmed)
        ->and($payment->paid_at->eq($firstPaidAt))->toBeTrue();
});

it('does not send a duplicate payment-confirmed notification when a webhook is redelivered', function () {
    Notification::fake();

    $buyer = BuyerProfile::factory()->create();
    $admin = User::factory()->admin()->create();
    $partRequest = PartRequest::factory()->for($buyer, 'buyer')->create(['status' => RequestStatus::Paid]);
    $payment = Payment::factory()->create([
        'part_request_id' => $partRequest->id,
        'gateway' => 'stripe',
        'gateway_reference' => 'pi_test_redelivered_notify',
        'status' => PaymentStatus::Pending,
    ]);

    app(ConfirmStripePaymentAction::class)->execute('pi_test_redelivered_notify');

    // Stripe redelivering the same already-confirmed event must hit the
    // "already-confirmed, ignored" early return -- not run
    // SendPaymentConfirmedNotificationsAction a second time. Without this,
    // Stripe's at-least-once webhook delivery would mean a buyer/admin
    // could be notified more than once for the exact same payment.
    app(ConfirmStripePaymentAction::class)->execute('pi_test_redelivered_notify');

    Notification::assertSentToTimes($buyer->user, PaymentConfirmedNotification::class, 1);
    Notification::assertSentToTimes($admin, PaymentConfirmedAdminNotification::class, 1);
});

it('confirms a payment that previously failed -- a retried PaymentIntent can still succeed', function () {
    $payment = Payment::factory()->create([
        'gateway' => 'stripe',
        'gateway_reference' => 'pi_test_789',
        'status' => PaymentStatus::Failed,
    ]);

    app(ConfirmStripePaymentAction::class)->execute('pi_test_789');

    expect($payment->refresh()->status)->toBe(PaymentStatus::Confirmed);
});

it('does nothing, and does not throw, for a PaymentIntent that does not match any payment', function () {
    $attempt = fn () => app(ConfirmStripePaymentAction::class)->execute('pi_unknown_intent');

    expect($attempt)->not->toThrow(Throwable::class);
    expect(Payment::count())->toBe(0);
});

it('only matches payments on the stripe gateway, never another gateway\'s row with a coincidentally equal reference', function () {
    $stubPayment = Payment::factory()->create([
        'gateway' => 'stub',
        'gateway_reference' => 'pi_test_shared',
        'status' => PaymentStatus::Pending,
    ]);

    app(ConfirmStripePaymentAction::class)->execute('pi_test_shared');

    expect($stubPayment->refresh()->status)->toBe(PaymentStatus::Pending);
});

// --- request status: awaiting_payment -> paid, only here -------------------------

it('moves the request from awaiting_payment to paid once the payment is confirmed', function () {
    $request = PartRequest::factory()->create(['status' => RequestStatus::AwaitingPayment]);
    Payment::factory()->create([
        'part_request_id' => $request->id,
        'gateway' => 'stripe',
        'gateway_reference' => 'pi_status_test',
        'status' => PaymentStatus::Pending,
    ]);

    app(ConfirmStripePaymentAction::class)->execute('pi_status_test');

    expect($request->fresh()->status)->toBe(RequestStatus::Paid)
        ->and($request->fresh()->paymentGateOpen())->toBeTrue();
});

it('moves a request whose earlier attempt failed to paid when the retried PaymentIntent succeeds', function () {
    $request = PartRequest::factory()->create(['status' => RequestStatus::AwaitingPayment]);
    Payment::factory()->create([
        'part_request_id' => $request->id,
        'gateway' => 'stripe',
        'gateway_reference' => 'pi_retry_test',
        'status' => PaymentStatus::Failed,
    ]);

    app(ConfirmStripePaymentAction::class)->execute('pi_retry_test');

    expect($request->fresh()->status)->toBe(RequestStatus::Paid);
});

it('never moves a request backwards -- one already past awaiting_payment keeps its status', function () {
    $request = PartRequest::factory()->create(['status' => RequestStatus::OrderedToVendor]);
    $payment = Payment::factory()->create([
        'part_request_id' => $request->id,
        'gateway' => 'stripe',
        'gateway_reference' => 'pi_ordered_test',
        'status' => PaymentStatus::Pending,
    ]);

    app(ConfirmStripePaymentAction::class)->execute('pi_ordered_test');

    expect($payment->refresh()->status)->toBe(PaymentStatus::Confirmed)
        ->and($request->fresh()->status)->toBe(RequestStatus::OrderedToVendor);
});

it('records the confirmed payment in the activity log once, even when the webhook is redelivered', function () {
    $request = PartRequest::factory()->create(['status' => RequestStatus::AwaitingPayment]);
    Payment::factory()->create([
        'part_request_id' => $request->id,
        'amount' => 61_000,
        'gateway' => 'stripe',
        'gateway_reference' => 'pi_test_logged',
        'status' => PaymentStatus::Pending,
    ]);

    app(ConfirmStripePaymentAction::class)->execute('pi_test_logged');
    app(ConfirmStripePaymentAction::class)->execute('pi_test_logged');

    $entry = Activity::query()->where('event', 'payment_confirmed')->sole();

    expect($entry->subject_type)->toBe(PartRequest::class)
        ->and($entry->subject_id)->toBe($request->id)
        ->and($entry->getProperty('amount'))->toBe(61_000)
        ->and($entry->getProperty('gateway'))->toBe('stripe');
});
