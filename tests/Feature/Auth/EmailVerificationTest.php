<?php

use App\Livewire\Auth\PasswordChange;
use App\Models\User;
use App\Models\VendorProfile;
use App\Services\PendingEmailVerification;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function verificationUrlFor(User $user): string
{
    return URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())],
    );
}

// --- verifying via the signed link -----------------------------------------

it('marks the email verified when the signed link is valid and fires Verified', function () {
    Event::fake([Verified::class]);

    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get(verificationUrlFor($user))
        ->assertRedirect('/');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();

    Event::assertDispatched(Verified::class);
});

it('rejects a tampered hash', function () {
    $user = User::factory()->unverified()->create();
    $otherUsersHash = sha1('someone-else@example.com');

    $url = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => $otherUsersHash],
    );

    $this->actingAs($user)->get($url)->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('rejects an expired/invalid signature', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get(route('verification.verify', ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())]))
        ->assertForbidden();
});

it('redirects a guest to login instead of erroring on the verify link', function () {
    $user = User::factory()->unverified()->create();

    $this->get(verificationUrlFor($user))->assertRedirect('/login');
});

it('does not re-fire Verified for an already-verified user', function () {
    Event::fake([Verified::class]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(verificationUrlFor($user))
        ->assertRedirect('/');

    Event::assertNotDispatched(Verified::class);
});

// --- resend ------------------------------------------------------------

it('resends the verification email for an unverified user', function () {
    Notification::fake();

    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->post('/email/verification-notification')
        ->assertRedirect();

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('does not resend for an already-verified user', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->actingAs($user)->post('/email/verification-notification');

    Notification::assertNothingSent();
});

it('redirects a guest posting to the resend endpoint to login', function () {
    $this->post('/email/verification-notification')->assertRedirect('/login');
});

// --- the verification banner --------------------------------------------

it('shows the verification banner for an unverified user and hides it once verified', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->get('/')->assertSee(__('auth.verification.banner'));

    $this->actingAs($user)->get(verificationUrlFor($user));

    $this->actingAs($user->fresh())->get('/')->assertDontSee(__('auth.verification.banner'));
});

// --- the whole loop: the `act` gate before and after verification -----------

it('blocks the act gate before verification and allows it after the real signed link is clicked', function () {
    // Vendor, not the factory default (buyer) -- this test is about the
    // verification loop specifically, and a buyer now carries an extra
    // approval condition on top of it (see BuyerApprovalGateTest).
    $user = User::factory()->vendor()->unverified()->create();

    expect($user->can('act'))->toBeFalse();

    $this->actingAs($user)->get(verificationUrlFor($user))->assertRedirect('/');

    expect($user->fresh()->can('act'))->toBeTrue();
});

// --- the "verified" confirmation, per role ----------------------------------
// The verify link redirects to '/', which redirects vendors and admins on to
// their own home -- the confirmation flash must survive that second hop.

function unverifiedVendor(array $userAttributes = []): User
{
    return VendorProfile::factory()
        ->for(User::factory()->vendor()->unverified()->state($userAttributes), 'user')
        ->create()
        ->user;
}

it('shows a vendor the verified confirmation on their inbox after clicking a valid link', function () {
    $vendor = unverifiedVendor();

    $response = $this->actingAs($vendor)->followingRedirects()->get(verificationUrlFor($vendor));

    $response->assertOk()
        ->assertSee(__('auth.verification.verified'))
        ->assertSee('data-flash="status"', false)
        ->assertDontSee(__('auth.verification.banner'));

    expect($vendor->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('lands the vendor on their inbox, carrying the confirmation through the home redirect', function () {
    $vendor = unverifiedVendor();

    $this->actingAs($vendor)->get(verificationUrlFor($vendor))
        ->assertRedirect('/')
        ->assertSessionHas('status', __('auth.verification.verified'));

    $this->get('/')
        ->assertRedirect(route('vendor.inbox'))
        ->assertSessionHas('status', __('auth.verification.verified'));

    $this->get(route('vendor.inbox'))->assertSee(__('auth.verification.verified'));

    // Shown once -- the next page no longer carries it.
    $this->get(route('vendor.inbox'))->assertDontSee(__('auth.verification.verified'));
});

it('tells an already-verified vendor their email is already verified', function () {
    $vendor = VendorProfile::factory()->create()->user;

    $this->actingAs($vendor)->followingRedirects()->get(verificationUrlFor($vendor))
        ->assertOk()
        ->assertSee(__('auth.verification.already_verified'))
        ->assertDontSee(__('auth.verification.verified'));
});

it('shows an admin the verified confirmation on the dashboard too', function () {
    $admin = User::factory()->admin()->unverified()->create();

    $this->actingAs($admin)->followingRedirects()->get(verificationUrlFor($admin))
        ->assertOk()
        ->assertSee(__('auth.verification.verified'));
});

it('still shows a buyer the verified confirmation', function () {
    $buyer = User::factory()->buyer()->unverified()->create();

    $this->actingAs($buyer)->followingRedirects()->get(verificationUrlFor($buyer))
        ->assertOk()
        ->assertSee(__('auth.verification.verified'));
});

it('keeps the signed-link protections for a vendor', function () {
    $vendor = unverifiedVendor();
    $otherVendor = unverifiedVendor();

    // Tampered hash.
    $this->actingAs($vendor)->get(URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $vendor->id, 'hash' => sha1('someone-else@example.com'),
    ]))->assertForbidden();

    // Unsigned.
    $this->actingAs($vendor)->get(route('verification.verify', [
        'id' => $vendor->id, 'hash' => sha1($vendor->getEmailForVerification()),
    ]))->assertForbidden();

    // Expired.
    $this->actingAs($vendor)->get(URL::temporarySignedRoute('verification.verify', now()->subMinute(), [
        'id' => $vendor->id, 'hash' => sha1($vendor->getEmailForVerification()),
    ]))->assertForbidden();

    // Another vendor's valid link, opened while signed in as this one.
    $this->actingAs($vendor)->get(verificationUrlFor($otherVendor))->assertForbidden();

    expect($vendor->fresh()->hasVerifiedEmail())->toBeFalse()
        ->and($otherVendor->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('sends a vendor still on a temporary password to change it first, without verifying', function () {
    // CLAUDE.md §14: admin-created accounts pass the forced-change gate
    // before the verification one -- unchanged by the confirmation fix.
    $vendor = unverifiedVendor(['must_change_password' => true]);

    $this->actingAs($vendor)->get(verificationUrlFor($vendor))->assertRedirect(route('password.change'));

    expect($vendor->fresh()->hasVerifiedEmail())->toBeFalse();
});

// --- a verification click made while still on a temporary password -------
// Bounced to password-change first (CLAUDE.md §14), but remembered and
// replayed afterwards, so the one click still verifies.

function tempPasswordVendor(): User
{
    return unverifiedVendor(['password' => Hash::make('temp-password'), 'must_change_password' => true]);
}

function changeTempPassword(User $user): Testable
{
    return Livewire::actingAs($user)
        ->test(PasswordChange::class)
        ->set('current_password', 'temp-password')
        ->set('password', 'New-strong-password1')
        ->set('password_confirmation', 'New-strong-password1')
        ->call('update');
}

it('verifies a temp-password vendor after they change their password, without a second click', function () {
    $vendor = tempPasswordVendor();
    $link = verificationUrlFor($vendor);

    // The click: password first, link remembered, nothing verified yet.
    $this->actingAs($vendor)->get($link)
        ->assertRedirect(route('password.change'))
        ->assertSessionHas(PendingEmailVerification::SESSION_KEY, $link);
    expect($vendor->fresh()->hasVerifiedEmail())->toBeFalse();

    // Changing the password sends them straight back to that link...
    changeTempPassword($vendor)->assertRedirect($link);
    expect(session()->has(PendingEmailVerification::SESSION_KEY))->toBeFalse();

    // ...which the browser follows: verified, with the confirmation.
    $this->actingAs($vendor->fresh())->followingRedirects()->get($link)
        ->assertOk()
        ->assertSee(__('auth.verification.verified'));

    expect($vendor->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and($vendor->fresh()->must_change_password)->toBeFalse();
});

it('resends the verification email when the remembered link expired meanwhile', function () {
    Notification::fake();
    $vendor = tempPasswordVendor();

    $this->actingAs($vendor)->get(verificationUrlFor($vendor))->assertRedirect(route('password.change'));

    $this->travel(61)->minutes(); // the link was valid for 60

    changeTempPassword($vendor)->assertRedirect('/');

    expect(session('status'))->toBe(__('auth.verification.link_expired_resent'))
        ->and($vendor->fresh()->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($vendor, VerifyEmail::class);
});

it('tells the user to use Resend if the replacement email cannot be sent', function () {
    $vendor = tempPasswordVendor();
    $this->actingAs($vendor)->get(verificationUrlFor($vendor));
    $this->travel(61)->minutes();

    Notification::shouldReceive('send')->andThrow(new RuntimeException('mail down'));

    changeTempPassword($vendor)->assertRedirect('/');

    expect(session('status'))->toBe(__('auth.verification.link_expired'));
});

it('remembers nothing but a verification link -- other pages still go home after the change', function () {
    $vendor = tempPasswordVendor();

    $this->actingAs($vendor)->get(route('vendor.inbox'))->assertRedirect(route('password.change'));

    changeTempPassword($vendor)->assertRedirect('/');
});

it('never replays a remembered link that belongs to someone else', function () {
    $vendor = tempPasswordVendor();
    $other = unverifiedVendor();
    session()->put(PendingEmailVerification::SESSION_KEY, verificationUrlFor($other));

    changeTempPassword($vendor)->assertRedirect('/');
});

it('does not replay the link for a user who got verified some other way meanwhile', function () {
    $vendor = tempPasswordVendor();
    $this->actingAs($vendor)->get(verificationUrlFor($vendor));
    $vendor->markEmailAsVerified();

    changeTempPassword($vendor->fresh())->assertRedirect('/');
});
