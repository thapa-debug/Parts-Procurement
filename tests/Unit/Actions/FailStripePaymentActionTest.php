<?php

use App\Actions\FailStripePaymentAction;
use App\Enums\PaymentStatus;
use App\Enums\RequestStatus;
use App\Models\PartRequest;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

it('marks a pending stripe payment failed', function () {
    $payment = Payment::factory()->create([
        'gateway' => 'stripe',
        'gateway_reference' => 'pi_test_123',
        'status' => PaymentStatus::Pending,
    ]);

    app(FailStripePaymentAction::class)->execute('pi_test_123');

    expect($payment->refresh()->status)->toBe(PaymentStatus::Failed);
});

it('never downgrades an already-confirmed payment -- captured money is never marked failed by a stray webhook', function () {
    $payment = Payment::factory()->create([
        'gateway' => 'stripe',
        'gateway_reference' => 'pi_test_456',
        'status' => PaymentStatus::Confirmed,
        'paid_at' => now(),
    ]);

    app(FailStripePaymentAction::class)->execute('pi_test_456');

    expect($payment->refresh()->status)->toBe(PaymentStatus::Confirmed);
});

it('does nothing, and does not throw, for a PaymentIntent that does not match any payment', function () {
    $attempt = fn () => app(FailStripePaymentAction::class)->execute('pi_unknown_intent');

    expect($attempt)->not->toThrow(Throwable::class);
    expect(Payment::count())->toBe(0);
});

it('leaves the request awaiting_payment after a declined attempt -- never paid', function () {
    $request = PartRequest::factory()->create(['status' => RequestStatus::AwaitingPayment]);
    Payment::factory()->create([
        'part_request_id' => $request->id,
        'gateway' => 'stripe',
        'gateway_reference' => 'pi_declined_test',
        'status' => PaymentStatus::Pending,
    ]);

    app(FailStripePaymentAction::class)->execute('pi_declined_test');

    expect($request->fresh()->status)->toBe(RequestStatus::AwaitingPayment);
});

it('records a failed payment in the activity log, but not for an already-confirmed one', function () {
    $request = PartRequest::factory()->create(['status' => RequestStatus::AwaitingPayment]);
    Payment::factory()->create([
        'part_request_id' => $request->id,
        'amount' => 52_000,
        'gateway' => 'stripe',
        'gateway_reference' => 'pi_test_declined_logged',
        'status' => PaymentStatus::Pending,
    ]);
    Payment::factory()->create([
        'gateway' => 'stripe',
        'gateway_reference' => 'pi_test_confirmed_ignored',
        'status' => PaymentStatus::Confirmed,
        'paid_at' => now(),
    ]);

    app(FailStripePaymentAction::class)->execute('pi_test_declined_logged');
    app(FailStripePaymentAction::class)->execute('pi_test_confirmed_ignored');

    $entry = Activity::query()->where('event', 'payment_failed')->sole();

    expect($entry->subject_id)->toBe($request->id)
        ->and($entry->getProperty('amount'))->toBe(52_000);
});
