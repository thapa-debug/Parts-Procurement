{{-- The password policy, stated up front and ticked off live as the user
types: used wherever a password is set (register, password change).
Mirrors Password::defaults() in AppServiceProvider exactly, with the same
Unicode classes Laravel's Password rule tests -- display only; the server
still validates. Expects an enclosing Alpine scope with `pw` (the typed
password). The help sentence works without JavaScript; the checklist is
the live layer on top. --}}
@props(['id' => 'password-rules'])

@php
    $rules = [
        'length' => '[...pw].length >= 8',
        'mixed_case' => '/\p{Ll}/u.test(pw) && /\p{Lu}/u.test(pw)',
        'number' => '/\p{N}/u.test(pw)',
        'symbol' => '/[\p{Z}\p{S}\p{P}]/u.test(pw)',
    ];
@endphp

<div id="{{ $id }}" {{ $attributes->class('flex flex-col gap-1') }}>
    <p class="text-xs text-slate-500">{{ __('auth.password_rules.help') }}</p>
    <ul class="flex flex-wrap gap-x-3.5 gap-y-1 text-xs text-slate-500" aria-hidden="true">
        @foreach ($rules as $key => $check)
            <li x-bind:class="({{ $check }}) && 'text-green-700'">
                <span x-text="({{ $check }}) ? '✓' : '•'">•</span>
                {{ __('auth.password_rules.'.$key) }}
            </li>
        @endforeach
    </ul>
</div>
