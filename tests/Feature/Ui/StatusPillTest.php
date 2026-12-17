<?php

use App\Enums\QualityRank;
use App\Enums\RequestStatus;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Lang;

// config/statuses.php is the one source of truth for how a status looks
// (heiwa-design-system.md §2) -- every DB status must be in it, and every
// label key it names must exist.

it('has a config entry with colours for every request status', function (RequestStatus $status) {
    $config = config("statuses.{$status->value}");

    expect($config)->toBeArray()
        ->and($config['bg'])->toMatch('/^#[0-9a-f]{6}$/')
        ->and($config['fg'])->toMatch('/^#[0-9a-f]{6}$/')
        ->and($config['dot'])->toMatch('/^#[0-9a-f]{6}$/')
        ->and($config['admin_label'])->not->toBeNull()
        ->and($config['buyer_label'])->not->toBeNull();

    foreach (['admin_label', 'admin_url_label', 'buyer_label', 'vendor_label'] as $field) {
        if (isset($config[$field])) {
            expect(Lang::has($config[$field], 'en', false))->toBeTrue("Missing en lang key {$config[$field]}");
        }
    }
})->with(RequestStatus::cases());

it('has no config entry for a status the enum does not have, except marked derived ones', function () {
    $enumValues = array_map(fn (RequestStatus $s) => $s->value, RequestStatus::cases());
    $real = collect(config('statuses'))->reject(fn (array $entry) => $entry['derived'] ?? false);
    $derived = collect(config('statuses'))->filter(fn (array $entry) => $entry['derived'] ?? false);

    expect($real->keys()->all())->toEqualCanonicalizing($enumValues);

    // A derived (display-only) key must never collide with a real status.
    foreach ($derived->keys() as $key) {
        expect(RequestStatus::tryFrom($key))->toBeNull();
    }
});

it('has labels and colours for every derived, display-only entry', function () {
    expect(config('statuses.quotes_to_review.derived'))->toBeTrue();

    foreach (['admin_label', 'buyer_label', 'vendor_label'] as $field) {
        expect(Lang::has(config("statuses.quotes_to_review.{$field}"), 'en', false))->toBeTrue();
    }
});

it('shows each audience only its own label', function () {
    $render = fn (string $audience) => Blade::render(
        '<x-ui.status-pill :status="$status" :audience="$audience" />',
        ['status' => RequestStatus::Paid, 'audience' => $audience],
    );

    expect($render('admin'))->toContain(e(__('statuses.admin.paid')))
        ->and($render('buyer'))->toContain(e(__('statuses.buyer.paid')))
        ->and($render('buyer'))->not->toContain(e(__('statuses.admin.paid')))
        // The vendor is never shown "paid" at all.
        ->and(trim($render('vendor')))->toBe('');
});

it('uses the URL-sourced override for the admin only', function () {
    $admin = Blade::render('<x-ui.status-pill status="ordered_to_vendor" audience="admin" url-sourced />');
    $buyer = Blade::render('<x-ui.status-pill status="ordered_to_vendor" audience="buyer" url-sourced />');

    expect($admin)->toContain(__('statuses.admin_url.ordered_to_vendor'))
        ->and($buyer)->toContain(__('statuses.buyer.ordered_to_vendor'))
        ->and($buyer)->not->toContain(__('statuses.admin_url.ordered_to_vendor'));
});

it('shows the buyer "paid" in success green, while the admin keeps the warm "act now" colour', function () {
    $render = fn (string $audience) => Blade::render(
        '<x-ui.status-pill status="paid" :audience="$audience" />',
        ['audience' => $audience],
    );

    expect($render('buyer'))->toContain('background: #e2f4e8; color: #17603a')
        ->toContain('background: #22a35a')
        ->not->toContain('#ffe8d9')
        ->and($render('admin'))->toContain('background: #ffe8d9; color: #9a3412')
        ->toContain('background: #ea580c');
});

it('shows the buyer "new" in neutral slate, while the admin keeps the warm "act now" colour', function () {
    $render = fn (string $audience) => Blade::render(
        '<x-ui.status-pill status="new" :audience="$audience" />',
        ['audience' => $audience],
    );

    expect($render('buyer'))->toContain('background: #eef0f3; color: #374151')
        ->toContain('background: #8b95a3')
        ->not->toContain('#fff3d6')
        ->and($render('admin'))->toContain('background: #fff3d6; color: #8a4b00')
        ->toContain('background: #e08a00');
});

it('only overrides colours for a known audience, with full valid colours', function () {
    foreach (config('statuses') as $key => $entry) {
        foreach ($entry['audience_colors'] ?? [] as $audience => $colors) {
            expect($audience)->toBeIn(['admin', 'buyer', 'vendor'], "Unknown audience [{$audience}] on [{$key}]");

            foreach (['bg', 'fg', 'dot'] as $field) {
                expect($colors[$field] ?? null)->toMatch('/^#[0-9a-f]{6}$/', "Bad {$field} for {$audience} on [{$key}]");
            }
        }
    }
});

it('renders a rank chip for every quality rank', function (QualityRank $rank) {
    expect(Blade::render('<x-ui.rank-chip :rank="$rank" />', ['rank' => $rank]))
        ->toContain(strtoupper($rank->value))
        ->toContain(__("ui.rank.{$rank->value}"));
})->with(QualityRank::cases());

// --- <x-ui.quote-badge> (§2.1) -----------------------------------------------

it('renders each per-quote state in its exact §2.1 colours', function (string $state, string $bg, string $fg) {
    $html = Blade::render('<x-ui.quote-badge :state="$state" />', ['state' => $state]);

    expect($html)->toContain("bg-[{$bg}]")
        ->toContain("text-[{$fg}]")
        ->toContain('data-quote-badge="'.$state.'"')
        ->toContain(e(__("admin.request_detail.{$state}_badge")));
})->with([
    'free' => ['free', '#f1f3f6', '#4b5563'],
    'presented' => ['presented', '#efebfc', '#5332a8'],
    'buyer selected' => ['buyer_selected', '#e9effa', '#1f4389'],
    'paid' => ['paid', '#e2f4e8', '#17603a'],
    'free confirmed (Paid colours)' => ['free_confirmed', '#e2f4e8', '#17603a'],
    'order confirmed' => ['order_confirmed', '#2954a6', '#ffffff'],
]);

// --- <x-ui.button busy-target> (§3.3 money button) ---------------------------

it('locks a busy-target button and swaps in a spinner while its action runs', function () {
    $html = Blade::render('<x-ui.button size="lg" wire:click="pay" busy-target="pay" busy-label="Paying…">Pay</x-ui.button>');

    expect($html)
        ->toContain('wire:loading.attr="disabled"')
        ->toContain('wire:target="pay"')
        ->toContain('h-12')
        ->toMatch('/wire:loading\.remove wire:target="pay"[^>]*>\s*Pay/')
        ->toMatch('/wire:loading\.inline-flex wire:target="pay"[^>]*>[\s\S]*animate-spin[\s\S]*Paying…/');
});
