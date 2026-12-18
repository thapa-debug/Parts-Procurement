<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines are used during authentication for various
    | messages that we need to display to the user. You are free to modify
    | these language lines according to your application's requirements.
    |
    */

    'failed' => 'These credentials do not match our records.',
    'password' => 'The provided password is incorrect.',
    'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',

    /*
    |--------------------------------------------------------------------------
    | UI copy — login screen
    |--------------------------------------------------------------------------
    */

    'login' => [
        'title' => 'Sign in',
        'heading' => 'Welcome back',
        'subheading' => 'Sign in to your Heiwa Parts account.',
        'email_label' => 'Email',
        'email_placeholder' => 'you@example.com',
        'password_label' => 'Password',
        'show' => 'Show',
        'hide' => 'Hide',
        'show_password' => 'Show password',
        'hide_password' => 'Hide password',
        'remember_label' => 'Keep me signed in on this device',
        'submit' => 'Sign in',
        'no_account' => 'New to Heiwa Parts?',
        'register_link' => 'Create a buyer account',
        'supplier_note' => 'Supplier in Japan? Sign in with the account Heiwa Parts set up for you.',
        // Deliberately Japanese inside the English file: it is addressed to
        // Japanese vendors on the shared login screen (rendered lang="ja").
        'supplier_note_ja' => '仕入先の方も同じ画面からログインできます。',
        'secure_note' => "Encrypted connection · we'll never ask for your password by email",
        'language_label' => 'Language',
        'language_coming_soon' => 'Japanese interface coming soon',
    ],

    /*
    |--------------------------------------------------------------------------
    | UI copy — auth brand panel (layouts/auth, x-auth.brand-panel)
    |--------------------------------------------------------------------------
    */

    'brand' => [
        'eyebrow' => 'Japanese auto parts · sourced for the world',
        'tagline_line1' => 'The right part from Japan.',
        'tagline_line2' => 'Verified before it ships.',
        'description' => 'Heiwa Parts sources used and new auto parts from trusted dismantlers and suppliers across Japan. Tell us the vehicle and part, compare graded options with real photos, and pay securely — we handle the rest.',
        'features' => [
            'suppliers' => [
                'title' => 'Vetted Japanese suppliers',
                'body' => 'One trusted broker between you and the source.',
            ],
            'graded' => [
                'title' => 'Graded S · A · B · C, with photos',
                'body' => 'Know the condition before you pay.',
            ],
            'secure' => [
                'title' => 'Secure payment, tracked delivery',
                'body' => 'Card payments by Stripe. Inspected in Yokohama, shipped with tracking.',
            ],
        ],
        'steps_label' => 'How it works',
        'steps' => [
            'account' => [
                'title' => 'Create your account',
                'body' => 'Our team reviews and approves new businesses.',
            ],
            'request' => [
                'title' => 'Request a part',
                'body' => 'Vehicle, chassis number and the part you need.',
            ],
            'compare' => [
                'title' => 'Compare graded options',
                'body' => 'Grade, photos, condition and price for each.',
            ],
            'pay' => [
                'title' => 'Pay and track',
                'body' => 'Pay by card. Inspected in Yokohama and shipped with tracking.',
            ],
        ],
        'copyright' => '© :year Heiwa Auto · Yokohama, Japan',
    ],

    /*
    |--------------------------------------------------------------------------
    | UI copy — forced password-change screen
    |--------------------------------------------------------------------------
    */

    /*
    |--------------------------------------------------------------------------
    | UI copy — the password policy (x-auth.password-rules)
    |--------------------------------------------------------------------------
    |
    | Shown wherever a password is set (register, password change). Mirrors
    | Password::defaults() in AppServiceProvider -- keep them in step.
    |
    */

    'password_rules' => [
        'help' => 'Use at least 8 characters, including an uppercase and a lowercase letter, a number, and a special character (e.g. ! ? # -).',
        'length' => '8+ characters',
        'mixed_case' => 'Upper & lowercase',
        'number' => 'A number',
        'symbol' => 'A special character',
    ],

    'password_change' => [
        'title' => 'Set a New Password',
        'heading' => 'Set a new password',
        'subheading' => 'You are signing in with a temporary password. Choose a new one to continue.',
        'current_password_label' => 'Current password',
        'new_password_label' => 'New password',
        'confirm_password_label' => 'Confirm new password',
        'submit' => 'Update password',
        'success' => 'Your password has been updated.',
    ],

    /*
    |--------------------------------------------------------------------------
    | UI copy — buyer self-registration screen
    |--------------------------------------------------------------------------
    */

    'register' => [
        'title' => 'Create account',
        'heading' => 'Create your buyer account',
        'name_label' => 'Full name',
        'name_placeholder' => 'e.g. Jane Smith',
        'email_label' => 'Work email',
        'email_placeholder' => 'you@example.com',
        'password_label' => 'Password',
        'confirm_password_label' => 'Confirm password',
        'company_name_label' => 'Company name',
        'company_name_placeholder' => 'e.g. Acme Imports Ltd',
        'phone_label' => 'Phone',
        'phone_hint' => '(for delivery and urgent order questions)',
        'phone_placeholder' => 'e.g. +61 4 1234 5678',
        'country_label' => 'Default destination country',
        'country_placeholder_option' => '-- Select a country --',
        'country_help' => 'Where parts you order will usually ship to -- can be changed per request later.',
        'submit' => 'Create account',
        'already_have_account' => 'Already have an account?',
        'login_link' => 'Sign in',
        // True to the flow: a self-registered buyer can log in at once but
        // starts unapproved (BuyerProfile::isApproved()), and is emailed by
        // ApproveBuyerAction once approved.
        'review_note' => "Every new business account is reviewed by our team. You can sign in right away, and we'll email you once you're approved to place requests.",
    ],

    /*
    |--------------------------------------------------------------------------
    | UI copy — email verification banner
    |--------------------------------------------------------------------------
    */

    'verification' => [
        'banner' => 'Please verify your email address before you can create or respond to requests.',
        'resend_button' => 'Resend verification email',
        'sent' => 'A new verification link has been sent to your email address.',
        'verified' => 'Your email address has been verified.',
        'already_verified' => 'Your email address is already verified.',
        // After a forced password change, when the verification link clicked before it had expired.
        'link_expired_resent' => 'Your password has been changed. Your verification link had expired, so we\'ve sent you a new one.',
        'link_expired' => 'Your password has been changed. Your verification link had expired -- please use "Resend verification email" above.',
    ],

];
