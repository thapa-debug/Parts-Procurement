<?php

use App\Enums\RequestStatus;
use App\Livewire\NotificationCenter;
use App\Models\BuyerProfile;
use App\Models\PartRequest;
use App\Notifications\UrlQuotePricedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function pricedUrlRequestForNotification(): PartRequest
{
    return PartRequest::factory()
        ->for(BuyerProfile::factory(), 'buyer')
        ->create([
            'status' => RequestStatus::Quoted,
            'part_name' => 'Alternator',
            'reference_url' => 'https://example.com/listing/123',
            'is_url_sourced' => true,
            'cost_price' => 45_000,
            'buyer_price' => 54_000,
        ]);
}

it('emails the buyer the pay-then-ship wording, not the generic vendor-quote wording', function () {
    $request = pricedUrlRequestForNotification();
    $buyerUser = $request->buyer->user;

    $mail = (new UrlQuotePricedNotification($request))->toMail($buyerUser);
    $body = (string) $mail->render();

    $params = ['request_code' => $request->request_code, 'part_name' => 'Alternator', 'buyer_price' => '54,000'];

    expect($mail->subject)->toBe(__('notifications.mail.quote_ready.subject', $params))
        ->and($mail->actionText)->toBe(__('notifications.mail.quote_ready.action'))
        ->and($body)->toContain(e(__('notifications.mail.quote_ready.intro', $params)))
        ->and($body)->toContain(e(__('notifications.mail.quote_ready.status')))
        ->and($body)->toContain(e(__('notifications.mail.quote_ready.shipping_note')))
        ->and($body)->toContain(e(__('notifications.mail.quote_ready.after_payment')))
        ->and($body)->not->toContain(e(__('notifications.mail.quote_presented.intro', $params)));

    // One details-table row: the part and its marked-up price.
    expect($mail->viewData['rows'])->toBe([['Alternator', '¥54,000']]);
});

it('never reveals URL sourcing, the cost, or the margin to the buyer (§4)', function () {
    $request = pricedUrlRequestForNotification();
    $buyerUser = $request->buyer->user;
    $notification = new UrlQuotePricedNotification($request);

    $payload = json_encode($notification->toArray($buyerUser)).(string) $notification->toMail($buyerUser)->render();

    expect($payload)->not->toContain('45000')
        ->and($payload)->not->toContain('45,000')
        ->and($payload)->not->toContain('example.com');

    // The buyer-facing wording itself (bell line, email, on-screen help).
    // The strings the email body is built from (the view adds only shared
    // chrome: button, sign-off, fallback link).
    $mail = $notification->toMail($buyerUser);
    $wording = strtolower(implode(' ', [
        __('notifications.types.quote_ready'),
        $mail->subject, $mail->viewData['intro'], $mail->viewData['status'],
        ...$mail->viewData['columns'], ...$mail->viewData['notes'], ...$mail->viewData['closingLines'],
        __('buyer.request_detail.quote_single_help'),
    ]));

    foreach (['url', 'link', 'sourced', 'margin', 'cost', 'vendor', 'supplier'] as $word) {
        expect($wording)->not->toContain($word);
    }
});

it('renders its own line in the buyer\'s notification centre', function () {
    $request = pricedUrlRequestForNotification();
    $buyerUser = $request->buyer->user;

    $buyerUser->notify(new UrlQuotePricedNotification($request));

    Livewire::actingAs($buyerUser)
        ->test(NotificationCenter::class)
        ->assertSee(__('notifications.types.quote_ready', [
            'part_name' => 'Alternator',
            'request_code' => $request->request_code,
            'buyer_price' => '54,000',
        ]));
});
