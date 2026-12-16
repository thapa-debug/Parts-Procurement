<?php

use App\Actions\CreateAdminManagedUserAction;
use App\Actions\ResetTemporaryPasswordAction;
use App\Enums\UserRole;
use App\Livewire\Auth\PasswordChange;
use App\Livewire\Auth\Register;
use App\Models\Country;
use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// The one password policy (Password::defaults(), AppServiceProvider):
// 8+ characters, upper AND lower case, a number, a special character.
// Enforced on every form where a user sets a password, and met by
// generated temporary passwords.

/** Each password-setting form, ready to submit with $password. */
function passwordForms(): array
{
    return [
        'registration' => function (string $password) {
            return Livewire::test(Register::class)
                ->set('name', 'Jane Buyer')
                ->set('email', 'jane@example.com')
                ->set('company_name', 'Acme Imports')
                ->set('phone', '090-0000-0000')
                ->set('country_id', Country::factory()->create()->id)
                ->set('password', $password)
                ->set('password_confirmation', $password)
                ->call('register');
        },
        'password change' => function (string $password) {
            $user = User::factory()->create(['password' => Hash::make('Current-password1')]);

            return Livewire::actingAs($user)
                ->test(PasswordChange::class)
                ->set('current_password', 'Current-password1')
                ->set('password', $password)
                ->set('password_confirmation', $password)
                ->call('update');
        },
    ];
}

dataset('password forms', fn () => array_map(fn ($form) => [$form], passwordForms()));

it('rejects a password with no uppercase letter, saying so', function (Closure $submit) {
    $component = $submit('lowercase-only-1');

    $component->assertHasErrors('password');
    expect($component->errors()->get('password'))
        ->toContain(__('validation.password.mixed', ['attribute' => 'password']));
})->with('password forms');

it('rejects a password with no special character, saying so', function (Closure $submit) {
    $component = $submit('NoSpecialChar1');

    $component->assertHasErrors('password');
    expect($component->errors()->get('password'))
        ->toContain(__('validation.password.symbols', ['attribute' => 'password']));
})->with('password forms');

it('still rejects a password with no number, or under 8 characters', function (Closure $submit, string $password) {
    $submit($password)->assertHasErrors('password');
})->with('password forms')->with([
    'no number' => 'No-Numbers-Here!',
    'too short' => 'Ab1-xyz',
]);

it('reports every unmet rule at once, not just the first', function (Closure $submit) {
    $component = $submit('lowercase');

    expect($component->errors()->get('password'))
        ->toContain(__('validation.password.mixed', ['attribute' => 'password']))
        ->toContain(__('validation.password.numbers', ['attribute' => 'password']))
        ->toContain(__('validation.password.symbols', ['attribute' => 'password']));
})->with('password forms');

it('accepts a password that meets every rule', function (Closure $submit) {
    $submit('Strong-pass1')->assertHasNoErrors('password');
})->with('password forms');

it('states the requirements up front on both forms', function () {
    $this->get('/register')->assertSee(__('auth.password_rules.help'));

    $user = User::factory()->create();
    $this->actingAs($user)->get(route('password.change'))->assertSee(__('auth.password_rules.help'));
});

// --- generated temporary passwords meet the same policy ------------------

it('always generates a temporary password that meets the policy', function () {
    foreach (range(1, 200) as $_) {
        $password = TemporaryPassword::generate();

        expect(strlen($password))->toBe(TemporaryPassword::LENGTH)
            ->and(Validator::make(['password' => $password], ['password' => [Password::defaults()]])->passes())->toBeTrue();
    }
});

it('issues policy-compliant temporary passwords on account creation and reset', function () {
    $created = app(CreateAdminManagedUserAction::class)->execute('Jane Vendor', 'jane@example.com', UserRole::Vendor);
    $reset = app(ResetTemporaryPasswordAction::class)->execute($created['user']);

    foreach ([$created['temporary_password'], $reset['temporary_password']] as $password) {
        expect(Validator::make(['password' => $password], ['password' => [Password::defaults()]])->passes())->toBeTrue();
    }
});
