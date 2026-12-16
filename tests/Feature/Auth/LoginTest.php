<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('renders the login page for a guest', function () {
    $this->get('/login')->assertOk()->assertSee(__('auth.login.heading'));
});

// --- the restyled (split-screen) form keeps its contract with the controller

it('keeps the login form posting the same fields to the same endpoint', function () {
    $html = $this->get('/login')->assertOk()->getContent();

    expect($html)
        ->toMatch('/<form[^>]*method="POST"[^>]*action="'.preg_quote(route('login'), '/').'"/')
        ->toContain('name="_token"')
        ->toMatch('/<input[^>]*type="email"[^>]*name="email"/s')
        ->toMatch('/<input[^>]*type="password"[^>]*name="password"/s')
        ->toMatch('/<input[^>]*type="checkbox"[^>]*name="remember"/s')
        ->toContain('href="'.route('register').'"')
        // Split-screen auth layout: brand panel, no app header/nav chrome.
        ->toContain(__('auth.brand.tagline_line1'))
        ->not->toContain(__('app.logout'));
});

it('re-fills the email and shows the error after a failed login', function () {
    $user = User::factory()->create();

    $this->from('/login')
        ->post('/login', ['email' => $user->email, 'password' => 'wrong-password', 'remember' => 'on'])
        ->assertRedirect('/login');

    $this->get('/login')
        ->assertSee('value="'.$user->email.'"', false)
        ->assertSee(__('auth.failed'))
        ->assertSee('aria-invalid="true"', false);
});

it('remembers the user when "keep me signed in" is ticked', function () {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => 'on']);

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->remember_token)->not->toBeNull();
});

// --- rate limiting (LoginRequest::ensureIsNotRateLimited) -------------------

it('locks out after five failed attempts and blocks even the correct password', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $_) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email');
    }

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');

    expect(session('errors')->first('email'))->toContain('Too many login attempts');

    $this->assertGuest();
});

it('rate-limits per email, not globally', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    foreach (range(1, 5) as $_) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
    }

    $this->post('/login', ['email' => $other->email, 'password' => 'password'])
        ->assertRedirect('/');

    $this->assertAuthenticatedAs($other);
});

it('clears prior failed attempts once a login succeeds', function () {
    $user = User::factory()->create();

    foreach (range(1, 4) as $_) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
    }

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/');

    $this->post('/logout');

    // If the 4 prior failures still counted, this single failure would already
    // be attempt 5 and trip the lockout -- it must not.
    $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors('email');

    expect(session('errors')->first('email'))->not->toContain('Too many login attempts');
});
