{{-- Presentation only: this is still the plain HTML form POSTing to
AuthenticatedSessionController@store / LoginRequest (see Login.php) --
field names (email, password, remember), @csrf and old('email') are the
contract with that controller. Layout: layouts/auth (split screen). --}}
<div class="flex w-full justify-center">
    <x-auth.language-switch />

    <form method="POST" action="{{ route('login') }}" class="flex w-full max-w-[400px] flex-col gap-5">
        @csrf

        <div class="flex flex-col gap-1.5">
            <h1 class="text-[28px] font-bold tracking-[-0.02em] text-ink">{{ __('auth.login.heading') }}</h1>
            <p class="text-[15px] text-slate-600">{{ __('auth.login.subheading') }}</p>
        </div>

        @if (session('status'))
            <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">{{ session('status') }}</div>
        @endif

        @if (session('error'))
            <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="alert">{{ session('error') }}</div>
        @endif

        <div class="flex flex-col gap-1.5">
            <label for="email" class="text-[13px] font-semibold text-ink">{{ __('auth.login.email_label') }}</label>
            <input
                id="email"
                type="email"
                name="email"
                value="{{ old('email') }}"
                required
                autofocus
                autocomplete="username"
                placeholder="{{ __('auth.login.email_placeholder') }}"
                @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                @class([
                    'h-[46px] rounded-lg border bg-white px-3.5 text-[15px] text-ink placeholder:text-slate-400 focus:outline-none focus:ring-3',
                    'border-red-400 focus:border-red-500 focus:ring-red-500/15' => $errors->has('email'),
                    'border-slate-300 focus:border-brand-600 focus:ring-brand-600/15' => ! $errors->has('email'),
                ])
            >
            @error('email')
                <p id="email-error" class="text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex flex-col gap-1.5" x-data="{ show: false }">
            <label for="password" class="text-[13px] font-semibold text-ink">{{ __('auth.login.password_label') }}</label>
            <div @class([
                'flex h-[46px] items-center rounded-lg border bg-white pr-1.5 pl-3.5 focus-within:ring-3',
                'border-red-400 focus-within:border-red-500 focus-within:ring-red-500/15' => $errors->has('password'),
                'border-slate-300 focus-within:border-brand-600 focus-within:ring-brand-600/15' => ! $errors->has('password'),
            ])>
                <input
                    id="password"
                    type="password"
                    x-bind:type="show ? 'text' : 'password'"
                    name="password"
                    required
                    autocomplete="current-password"
                    @error('password') aria-invalid="true" aria-describedby="password-error" @enderror
                    class="min-w-0 flex-1 border-0 bg-transparent p-0 text-[15px] text-ink focus:ring-0 focus:outline-none"
                >
                <button
                    type="button"
                    x-on:click="show = ! show"
                    x-bind:aria-label="show ? @js(__('auth.login.hide_password')) : @js(__('auth.login.show_password'))"
                    aria-controls="password"
                    aria-label="{{ __('auth.login.show_password') }}"
                    class="h-[34px] rounded-md px-2.5 text-[13px] font-semibold text-slate-600 hover:bg-slate-100 hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600"
                >
                    <span x-text="show ? @js(__('auth.login.hide')) : @js(__('auth.login.show'))">{{ __('auth.login.show') }}</span>
                </button>
            </div>
            @error('password')
                <p id="password-error" class="text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <label class="flex cursor-pointer items-center gap-2.5 text-sm text-slate-700">
            <input
                type="checkbox"
                name="remember"
                @checked(old('remember'))
                class="size-4 accent-brand-600"
            >
            {{ __('auth.login.remember_label') }}
        </label>

        <button
            type="submit"
            class="h-12 rounded-[10px] bg-brand-600 text-[15px] font-semibold text-white transition hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2"
        >
            {{ __('auth.login.submit') }}
        </button>

        <div class="flex items-center gap-3 text-xs text-slate-500">
            <span class="h-px flex-1 bg-slate-200"></span>
            {{ __('auth.login.no_account') }}
            <span class="h-px flex-1 bg-slate-200"></span>
        </div>

        <a
            href="{{ route('register') }}"
            class="flex h-12 items-center justify-center rounded-[10px] border border-slate-300 bg-white text-[15px] font-semibold text-ink transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600"
        >
            {{ __('auth.login.register_link') }}
        </a>

        <p class="mt-1 text-center text-[13px] leading-normal text-slate-500">
            {{ __('auth.login.supplier_note') }}<br>
            <span lang="ja">{{ __('auth.login.supplier_note_ja') }}</span>
        </p>
    </form>

    <p class="absolute bottom-6 inline-flex items-center gap-1.5 px-5 text-center text-xs text-slate-500">
        <svg class="size-[13px] flex-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
        {{ __('auth.login.secure_note') }}
    </p>
</div>
