<?php

use App\Livewire\Auth\Register;
use App\Models\BuyerProfile;
use App\Models\Country;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function fillValidRegisterForm($component)
{
    return $component
        ->set('name', 'Jane Buyer')
        ->set('email', 'jane@example.com')
        ->set('password', 'My-strong-password1')
        ->set('password_confirmation', 'My-strong-password1')
        ->set('company_name', 'Acme Imports')
        ->set('phone', '090-0000-0000')
        ->set('country_id', Country::factory()->create()->id);
}

it('renders the registration page for a guest', function () {
    $this->get('/register')->assertOk()->assertSee(__('auth.register.heading'));
});

// --- the restyled (split-screen) form keeps every binding ----------------

it('keeps every field bound to the component and submitting to register()', function () {
    $html = $this->get('/register')->assertOk()->getContent();

    foreach (['name', 'email', 'password', 'password_confirmation', 'company_name', 'country_id', 'phone'] as $field) {
        expect($html)->toContain('wire:model="'.$field.'"');
    }

    expect($html)
        ->toContain('wire:submit="register"')
        ->toContain('href="'.route('login').'"')
        // Split-screen auth layout with the register page's steps list.
        ->toContain(__('auth.brand.steps.account.title'))
        ->not->toContain(__('auth.brand.features.suppliers.title'))
        ->not->toContain(__('app.logout'));
});

it('marks the failing field invalid and shows its message', function () {
    Livewire::test(Register::class)
        ->call('register')
        ->assertHasErrors(['name' => 'required'])
        ->assertSeeHtml('id="name-error"')
        ->assertSeeHtml('aria-invalid="true"');
});

it('shows the features list on login, not the register steps', function () {
    $this->get('/login')
        ->assertSee(__('auth.brand.features.suppliers.title'))
        ->assertDontSee(__('auth.brand.steps.account.title'));
});

it('offers only active countries in the dropdown, excluding inactive ones', function () {
    $active = Country::factory()->create(['name' => 'Active Land']);
    $inactive = Country::factory()->inactive()->create(['name' => 'Inactive Land']);

    Livewire::test(Register::class)
        ->assertSee('Active Land')
        ->assertDontSee('Inactive Land');

    expect($active->is_active)->toBeTrue()
        ->and($inactive->is_active)->toBeFalse();
});

it('registers a buyer, logs them in immediately, and sends a verification email', function () {
    Notification::fake();

    fillValidRegisterForm(Livewire::test(Register::class))
        ->call('register')
        ->assertRedirect('/');

    $user = User::where('email', 'jane@example.com')->firstOrFail();

    expect($user->must_change_password)->toBeFalse()
        ->and($user->hasVerifiedEmail())->toBeFalse()
        ->and(BuyerProfile::where('user_id', $user->id)->exists())->toBeTrue();

    $this->assertAuthenticatedAs($user);

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('rejects an incomplete registration form', function () {
    Livewire::test(Register::class)
        ->call('register')
        ->assertHasErrors([
            'name', 'email', 'password', 'company_name', 'phone', 'country_id',
        ]);

    expect(User::count())->toBe(0);
});

it('rejects a duplicate email', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    fillValidRegisterForm(Livewire::test(Register::class))
        ->set('email', 'taken@example.com')
        ->call('register')
        ->assertHasErrors(['email']);
});

it('rejects a mismatched password confirmation', function () {
    fillValidRegisterForm(Livewire::test(Register::class))
        ->set('password_confirmation', 'does-not-match')
        ->call('register')
        ->assertHasErrors(['password']);
});

it('rejects a weak password', function () {
    fillValidRegisterForm(Livewire::test(Register::class))
        ->set('password', 'short')
        ->set('password_confirmation', 'short')
        ->call('register')
        ->assertHasErrors(['password']);
});

// --- end-to-end: real registration -> immediate login -> unverified banner --

it('lets a newly registered buyer reach the app immediately and see the verification banner', function () {
    Notification::fake();

    fillValidRegisterForm(Livewire::test(Register::class))
        ->call('register')
        ->assertRedirect('/');

    $this->get('/')
        ->assertOk()
        ->assertSee(__('auth.verification.banner'));
});
