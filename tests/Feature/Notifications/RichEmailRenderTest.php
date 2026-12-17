<?php

use App\Enums\PaymentStatus;
use App\Enums\RequestStatus;
use App\Enums\ShippingMethod;
use App\Models\BuyerProfile;
use App\Models\PartRequest;
use App\Models\Payment;
use App\Models\PresentedQuote;
use App\Notifications\OrderShippedNotification;
use App\Notifications\PaymentConfirmedNotification;
use App\Notifications\QuotePresentedNotification;
use App\Notifications\UrlQuotePricedNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;

uses(RefreshDatabase::class);

// Regression guard for the rich (markdown-view) buyer emails: render each
// one end to end and fail on anything a reader should never see -- an
// unresolved lang key ("notifications.mail.x.title", "carriers.x"), an
// unsubstituted :placeholder, or a stored carrier key ("dhl_express")
// instead of its display name. A missing key makes Laravel print the key
// itself, so this catches the whole class of bug, not one email.

/**
 * The email's visible text: subject plus the rendered HTML minus the
 * <style> block, tags stripped, entities decoded.
 */
function richEmailText(MailMessage $mail): string
{
    $html = preg_replace('#<style.*?</style>#s', '', (string) $mail->render());

    return $mail->subject.' '.html_entity_decode(strip_tags($html));
}

function expectNoUnresolvedText(string $text): void
{
    foreach (['notifications.', 'carriers.', 'enums.', 'receipt.'] as $prefix) {
        expect(str_contains($text, $prefix))->toBeFalse("email shows an unresolved [{$prefix}...] lang key");
    }

    expect(preg_match('/(?<![\w\/]):[a-z_]{3,}\b/', $text, $match))->toBe(0, 'email shows an unsubstituted placeholder: '.($match[0] ?? ''));
}

function buyerRequestForEmail(array $attributes = []): PartRequest
{
    return PartRequest::factory()->for(BuyerProfile::factory(), 'buyer')->create($attributes);
}

it('renders every rich buyer email with no unresolved lang key or placeholder', function (array $built) {
    [$notification, $notifiable] = $built;

    expectNoUnresolvedText(richEmailText($notification->toMail($notifiable)));
})->with([
    'quote ready (one presented option)' => function () {
        $request = buyerRequestForEmail(['status' => RequestStatus::Quoted]);

        return [new QuotePresentedNotification($request, new Collection([PresentedQuote::factory()->create(['part_request_id' => $request->id])])), $request->buyer->user];
    },
    'quote ready (several options)' => function () {
        $request = buyerRequestForEmail(['status' => RequestStatus::Quoted]);

        return [new QuotePresentedNotification($request, PresentedQuote::factory()->count(3)->create(['part_request_id' => $request->id])), $request->buyer->user];
    },
    'quote ready (URL-sourced)' => function () {
        $request = buyerRequestForEmail(['status' => RequestStatus::Quoted, 'is_url_sourced' => true, 'buyer_price' => 54_000]);

        return [new UrlQuotePricedNotification($request), $request->buyer->user];
    },
    'payment confirmed (paid)' => function () {
        $request = buyerRequestForEmail(['status' => RequestStatus::Paid, 'buyer_price' => 54_000, 'shipping_method' => ShippingMethod::Dhl, 'shipping_fee' => 15_000]);
        $payment = Payment::factory()->create(['part_request_id' => $request->id, 'amount' => 69_000, 'status' => PaymentStatus::Confirmed, 'paid_at' => now()]);

        return [new PaymentConfirmedNotification($payment), $request->buyer->user];
    },
    'payment confirmed (free)' => function () {
        $request = buyerRequestForEmail(['status' => RequestStatus::Paid, 'is_free' => true, 'buyer_price' => 0, 'shipping_fee' => 0]);
        $payment = Payment::factory()->create(['part_request_id' => $request->id, 'amount' => 0, 'status' => PaymentStatus::Confirmed, 'gateway' => 'waived', 'paid_at' => now()]);

        return [new PaymentConfirmedNotification($payment), $request->buyer->user];
    },
    'order shipped' => function () {
        $request = buyerRequestForEmail([
            'status' => RequestStatus::Shipped, 'shipping_method' => ShippingMethod::Standard,
            'buyer_carrier' => 'dhl_express', 'buyer_tracking' => '1234567890', 'shipped_to_buyer_at' => now(),
        ]);

        return [new OrderShippedNotification($request), $request->buyer->user];
    },
]);

it('shows every international carrier by its display name in the order-shipped email, never the stored key', function (string $carrierKey) {
    $request = buyerRequestForEmail([
        'status' => RequestStatus::Shipped, 'shipping_method' => ShippingMethod::Dhl,
        'buyer_carrier' => $carrierKey, 'buyer_tracking' => 'TRACK-1', 'shipped_to_buyer_at' => now(),
    ]);
    $notification = new OrderShippedNotification($request);

    $text = richEmailText($notification->toMail($request->buyer->user));
    $bell = __('notifications.types.order_shipped', $notification->toArray($request->buyer->user));

    expectNoUnresolvedText($text);
    expect(str_contains($text, __('carriers.'.$carrierKey)))->toBeTrue("email is missing the display name for [{$carrierKey}]")
        ->and(str_contains($bell, __('carriers.'.$carrierKey)))->toBeTrue("bell line is missing the display name for [{$carrierKey}]")
        ->and(str_contains($text, 'TRACK-1'))->toBeTrue();

    // Keys with an underscore can't occur in normal words, so their raw
    // form showing up means the label lookup was skipped.
    if (str_contains($carrierKey, '_')) {
        expect(str_contains($text.$bell, $carrierKey))->toBeFalse("email shows the raw carrier key [{$carrierKey}]");
    }
})->with(array_values(array_diff((require __DIR__.'/../../../config/carriers.php')['international'], ['other'])));

it('shows a typed "Other" carrier exactly as typed', function () {
    $request = buyerRequestForEmail([
        'status' => RequestStatus::Shipped, 'buyer_carrier' => 'Nippon Express Air',
        'buyer_tracking' => 'NX-1', 'shipped_to_buyer_at' => now(),
    ]);

    $text = richEmailText((new OrderShippedNotification($request))->toMail($request->buyer->user));

    expectNoUnresolvedText($text);
    expect(str_contains($text, 'Nippon Express Air'))->toBeTrue();
});

it('would catch a missing key -- the guard is not vacuous', function () {
    expect(fn () => expectNoUnresolvedText('Your order — notifications.mail.order_shipped.title'))->toThrow(Exception::class)
        ->and(fn () => expectNoUnresolvedText('Carrier: carriers.dhl_express'))->toThrow(Exception::class)
        ->and(fn () => expectNoUnresolvedText('Your order :request_code has shipped'))->toThrow(Exception::class);
});
