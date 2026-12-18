<?php

use App\Enums\EventKind;
use App\Livewire\NotificationCenter;
use App\Models\BuyerProfile;
use App\Models\PartRequest;
use App\Models\PresentedQuote;
use App\Models\User;
use App\Notifications\BuyerApprovedNotification;
use App\Notifications\PartRequestSubmittedNotification;
use App\Notifications\QuotePresentedNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('shows an empty state when the user has no notifications', function () {
    $user = User::factory()->admin()->create();

    Livewire::actingAs($user)
        ->test(NotificationCenter::class)
        ->assertSee(__('notifications.center.empty'))
        ->assertDontSee('99+');
});

it('shows the unread count badge and renders the notification\'s text', function () {
    $admin = User::factory()->admin()->create();
    $buyer = BuyerProfile::factory()->create(['company_name' => 'Acme Imports']);
    $request = PartRequest::factory()->for($buyer, 'buyer')->create(['part_name' => 'Alternator']);

    $admin->notify(new PartRequestSubmittedNotification($request));

    Livewire::actingAs($admin)
        ->test(NotificationCenter::class)
        ->assertSee('1') // the unread badge
        ->assertSee(__('notifications.types.part_request_submitted', [
            'buyer_company_name' => 'Acme Imports',
            'part_name' => 'Alternator',
        ]));
});

it('formats the marked-up buyer_price with thousands separators in the rendered text', function () {
    $buyerProfile = BuyerProfile::factory()->create();
    $request = PartRequest::factory()->for($buyerProfile, 'buyer')->create();
    $presentedQuote = PresentedQuote::factory()->for($request, 'partRequest')->create(['buyer_price' => 54_000]);

    $buyerProfile->user->notify(new QuotePresentedNotification($request, new Collection([$presentedQuote])));

    Livewire::actingAs($buyerProfile->user)
        ->test(NotificationCenter::class)
        ->assertSee('54,000');
});

it('renders one count-aware line for a batch of presented quotes, from the lowest price', function () {
    $buyerProfile = BuyerProfile::factory()->create();
    $request = PartRequest::factory()->for($buyerProfile, 'buyer')->create();
    $quotes = new Collection([
        PresentedQuote::factory()->for($request, 'partRequest')->create(['buyer_price' => 60_000]),
        PresentedQuote::factory()->for($request, 'partRequest')->create(['buyer_price' => 54_000]),
    ]);

    $buyerProfile->user->notify(new QuotePresentedNotification($request, $quotes));

    Livewire::actingAs($buyerProfile->user)
        ->test(NotificationCenter::class)
        ->assertSee(trans_choice('notifications.types_counted.quote_presented', 2, [
            'count' => 2,
            'request_code' => $request->request_code,
            'buyer_price' => '54,000',
        ]));
});

it('still renders a quote_presented record stored before batching (no option_count)', function () {
    $buyerProfile = BuyerProfile::factory()->create();
    $buyerProfile->user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => QuotePresentedNotification::class,
        'data' => ['type' => 'quote_presented', 'request_id' => 1, 'request_code' => 'REQ-000001', 'buyer_price' => 54_000, 'url' => '/'],
    ]);

    Livewire::actingAs($buyerProfile->user)
        ->test(NotificationCenter::class)
        ->assertSee(__('notifications.types.quote_presented', ['request_code' => 'REQ-000001', 'buyer_price' => '54,000']));
});

it('marks a notification read and redirects to its url when clicked', function () {
    $admin = User::factory()->admin()->create();
    $admin->notify(new BuyerApprovedNotification);

    $notification = $admin->notifications()->first();

    Livewire::actingAs($admin)
        ->test(NotificationCenter::class)
        ->call('markAsRead', $notification->id)
        ->assertRedirect(route('buyer.requests.index'));

    expect($notification->fresh()->read_at)->not->toBeNull();
});

it('marks every unread notification read in one action', function () {
    $admin = User::factory()->admin()->create();
    $admin->notify(new BuyerApprovedNotification);
    $admin->notify(new BuyerApprovedNotification);

    expect($admin->unreadNotifications()->count())->toBe(2);

    Livewire::actingAs($admin)
        ->test(NotificationCenter::class)
        ->call('markAllAsRead');

    expect($admin->unreadNotifications()->count())->toBe(0);
});

it('never lets a user mark, or discover, another user\'s notification by guessing its id', function () {
    $owner = User::factory()->admin()->create();
    $owner->notify(new BuyerApprovedNotification);
    $ownersNotification = $owner->notifications()->first();

    $otherUser = User::factory()->admin()->create();

    Livewire::actingAs($otherUser)
        ->test(NotificationCenter::class)
        ->call('markAsRead', $ownersNotification->id);

    expect($ownersNotification->fresh()->read_at)->toBeNull();
});

// --- icon tiles (display only; same EventKind scheme as the dashboard feed) ---

/** A stored database notification of $type for $user, as the notify() channel writes it. */
function storedNotification(User $user, string $type, array $data = []): void
{
    $user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => 'App\\Notifications\\TestNotification',
        'data' => ['type' => $type, 'url' => '/', 'request_code' => 'REQ-000001', ...$data],
    ]);
}

it('renders each notification type with its mapped icon tile', function (string $type, string $kind, string $tone, string $icon) {
    $user = User::factory()->admin()->create();
    storedNotification($user, $type);

    $html = Livewire::actingAs($user)->test(NotificationCenter::class)->html();

    expect($html)->toContain('data-kind="'.$kind.'" data-tone="'.$tone.'" data-icon="'.$icon.'"');
})->with([
    'payment (buyer)' => ['payment_confirmed', 'payment', 'green', 'pay'],
    'payment (buyer, free)' => ['payment_confirmed_free', 'payment', 'green', 'pay'],
    'payment (admin)' => ['payment_confirmed_admin', 'payment', 'green', 'pay'],
    'payment (admin, free)' => ['payment_confirmed_admin_free', 'payment', 'green', 'pay'],
    'payment (admin, URL)' => ['payment_confirmed_admin_url', 'payment', 'green', 'pay'],
    'quote presented' => ['quote_presented', 'quote', 'orange', 'quote'],
    'URL quote ready' => ['quote_ready', 'quote', 'orange', 'quote'],
    'quote selected' => ['quote_selected', 'quote', 'orange', 'quote'],
    'vendor responded' => ['vendor_response_submitted', 'quote', 'orange', 'quote'],
    'new request' => ['part_request_submitted', 'new_request', 'amber', 'new'],
    'new inquiry (vendor)' => ['request_broadcast', 'new_request', 'amber', 'new'],
    'order confirmed' => ['order_confirmed_to_vendor', 'order_confirmed', 'blue', 'order'],
    'vendor shipped' => ['vendor_shipped', 'vendor_shipped', 'slate', 'ship'],
    'vendor handed over' => ['vendor_handed_over', 'vendor_shipped', 'slate', 'ship'],
    'shipped to buyer' => ['order_shipped', 'shipped', 'teal', 'ship'],
    'delivered' => ['order_delivered', 'delivered', 'teal', 'check'],
    'buyer registered' => ['buyer_registered', 'buyer', 'grey', 'user'],
    'buyer approved' => ['buyer_approved', 'buyer', 'grey', 'user'],
]);

it('maps every notification type the app has a line for -- none falls back to the neutral tile', function () {
    $lines = (require lang_path('en/notifications.php'))['types'];

    $unmapped = array_values(array_filter(
        array_keys($lines),
        fn (string $type) => EventKind::forNotificationType($type) === EventKind::Other,
    ));

    expect($unmapped)->toBe([]);
});

it('gives an unmapped type the neutral default tile, and still shows the notification', function () {
    $user = User::factory()->admin()->create();
    storedNotification($user, 'some_future_type');

    $html = Livewire::actingAs($user)->test(NotificationCenter::class)->html();

    expect($html)->toContain('data-kind="other" data-tone="grey" data-icon="bell"')
        ->and(substr_count($html, 'data-kind="'))->toBe(1);
});

it('keeps the unread count and mark-as-read working alongside the tiles', function () {
    $admin = User::factory()->admin()->create();
    $admin->notify(new BuyerApprovedNotification);
    $admin->notify(new BuyerApprovedNotification);
    $first = $admin->notifications()->first();

    $component = Livewire::actingAs($admin)->test(NotificationCenter::class);

    expect($component->html())->toMatch('/ring-white">\s*2\s*</')
        ->and(substr_count($component->html(), 'data-kind="buyer"'))->toBe(2);

    $component->call('markAsRead', $first->id)->assertRedirect(route('buyer.requests.index'));

    expect($first->fresh()->read_at)->not->toBeNull()
        ->and($admin->unreadNotifications()->count())->toBe(1);
});

it('renders the recent list up front with each row\'s read state, and no loading spinner', function () {
    $admin = User::factory()->admin()->create();
    $admin->notify(new BuyerApprovedNotification);
    $admin->notify(new BuyerApprovedNotification);
    $admin->notifications()->latest()->first()->markAsRead();

    $html = Livewire::actingAs($admin)->test(NotificationCenter::class)->html();

    // Opening is client-side (Alpine), so the rows must already be there.
    expect(substr_count($html, 'data-unread="true"'))->toBe(1)
        ->and(substr_count($html, 'data-unread="false"'))->toBe(1)
        ->and(str_contains($html, 'animate-spin'))->toBeFalse()
        ->and(str_contains($html, 'x-show="open"'))->toBeTrue();
});
