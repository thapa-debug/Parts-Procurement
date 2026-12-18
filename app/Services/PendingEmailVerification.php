<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Keeps an admin-created user's verification click from being lost.
 *
 * CLAUDE.md §14: a temporary-password account changes its password before
 * anything else, verification included -- so EnsureMustChangePassword
 * bounces the verification link to the password-change page. Instead of
 * dropping the click, the middleware remember()s the link (server-side, in
 * the session), and once the password is changed the user is sent back
 * to it (afterPasswordChange()). The link is then handled exactly as a
 * fresh click: the `signed` middleware and EmailVerificationRequest check
 * it again, so nothing about its security changes -- this only replays a
 * URL the user already opened.
 *
 * If the link expired in the meantime, a new verification email is sent
 * instead (the same as the banner's "Resend" button) and the user is told.
 */
class PendingEmailVerification
{
    public const SESSION_KEY = 'auth.pending_verification_url';

    /** Called by EnsureMustChangePassword as it redirects a verification click. */
    public function remember(Request $request): void
    {
        if ($request->isMethod('GET') && $request->routeIs('verification.verify')) {
            $request->session()->put(self::SESSION_KEY, $request->fullUrl());
        }
    }

    /**
     * Where to send $user once their password is changed: the remembered
     * verification link if it's still usable, otherwise null (the normal
     * home redirect) -- having resent the email if the link had expired.
     * Always clears what was remembered.
     */
    public function afterPasswordChange(User $user): ?string
    {
        $url = session()->pull(self::SESSION_KEY);

        if (! is_string($url) || $user->hasVerifiedEmail()) {
            return null;
        }

        $link = Request::create($url);

        // Only ever a link for this same user (it was opened while signed
        // in as them) -- but never replay anything else.
        if ($link->segment(3) !== (string) $user->getKey()) {
            return null;
        }

        if (URL::hasValidSignature($link)) {
            return $url;
        }

        try {
            $user->sendEmailVerificationNotification();
            session()->flash('status', __('auth.verification.link_expired_resent'));
        } catch (Throwable $e) {
            // Best-effort (CLAUDE.md §10): the banner's Resend button is
            // still there.
            report($e);
            session()->flash('status', __('auth.verification.link_expired'));
        }

        return null;
    }
}
