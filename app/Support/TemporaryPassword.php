<?php

namespace App\Support;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * The admin-issued temporary password (CreateAdminManagedUserAction,
 * ResetTemporaryPasswordAction): shown once to the admin, replaced by the
 * user on first login (EnsureMustChangePassword).
 *
 * Str::password() guarantees a letter, a number and a symbol, but not both
 * letter cases -- so a generated password could, rarely, miss the app's own
 * policy (Password::defaults(), set in AppServiceProvider). Regenerating
 * until it passes keeps temporary passwords to exactly the same rule as one
 * a user picks. With 16 characters a retry is rare (well under 1%).
 */
class TemporaryPassword
{
    public const LENGTH = 16;

    public static function generate(): string
    {
        do {
            $password = Str::password(self::LENGTH);
        } while (Validator::make(['password' => $password], ['password' => [Password::defaults()]])->fails());

        return $password;
    }
}
