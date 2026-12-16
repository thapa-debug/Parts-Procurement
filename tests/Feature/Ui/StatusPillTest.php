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

it('has no config entry for a status the enum does not have', function () {
    $enumValues = array_map(fn (RequestStatus $s) => $s->value, RequestStatus::cases());

    expect(array_keys(config('statuses')))->toEqualCanonicalizing($enumValues);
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

it('renders a rank chip for every quality rank', function (QualityRank $rank) {
    expect(Blade::render('<x-ui.rank-chip :rank="$rank" />', ['rank' => $rank]))
        ->toContain(strtoupper($rank->value))
        ->toContain(__("ui.rank.{$rank->value}"));
})->with(QualityRank::cases());
