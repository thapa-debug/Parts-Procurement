<?php

namespace App\Livewire\Auth;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Renders the login card only -- submission is a plain HTML form POSTing to
 * the tested AuthenticatedSessionController@store / LoginRequest pair
 * (rate limiting included), not a wire:submit handler. Duplicating that
 * authentication logic here would risk the two paths drifting apart on a
 * security-critical flow.
 *
 * Uses the full-bleed split-screen auth layout (layouts/auth), not the
 * app layout with its header/nav.
 */
#[Layout('components.layouts.auth')]
class Login extends Component
{
    public function render(): View
    {
        return view('livewire.auth.login')->title(__('auth.login.title'));
    }
}
