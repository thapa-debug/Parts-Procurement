{{-- Presentation only: the same Livewire form as before -- every field's
wire:model, wire:submit="register", the validation rules and error
messages, and the active-countries dropdown are unchanged (see
Register.php). Layout: layouts/auth (split screen, steps list), the
pair of the login page. --}}
@php
    $inputClasses = fn (string $field) => [
        'h-11 w-full rounded-lg border bg-white px-3 text-[15px] text-ink placeholder:text-slate-400 focus:outline-none focus:ring-3',
        'border-red-400 focus:border-red-500 focus:ring-red-500/15' => $errors->has($field),
        'border-slate-300 focus:border-brand-600 focus:ring-brand-600/15' => ! $errors->has($field),
    ];
@endphp

<div class="flex w-full justify-center">
    <x-auth.language-switch />

    <form wire:submit="register" class="flex w-full max-w-[460px] flex-col gap-[18px]">
        <div class="flex flex-col gap-1.5">
            <h1 class="text-[28px] font-bold tracking-[-0.02em] text-ink">{{ __('auth.register.heading') }}</h1>
            <p class="text-[15px] text-slate-600">
                {{ __('auth.register.already_have_account') }}
                <a href="{{ route('login') }}" class="font-semibold text-brand-600 hover:text-brand-700">{{ __('auth.register.login_link') }}</a>
            </p>
        </div>

        <div class="flex flex-col gap-3.5">
            <div class="flex flex-col gap-1.5">
                <label for="name" class="text-[13px] font-semibold text-ink">
                    {{ __('auth.register.name_label') }} <x-required-mark />
                </label>
                <input
                    id="name"
                    type="text"
                    wire:model="name"
                    required
                    autofocus
                    autocomplete="name"
                    placeholder="{{ __('auth.register.name_placeholder') }}"
                    @error('name') aria-invalid="true" aria-describedby="name-error" @enderror
                    @class($inputClasses('name'))
                >
                @error('name')
                    <p id="name-error" class="text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-col gap-1.5">
                <label for="email" class="text-[13px] font-semibold text-ink">
                    {{ __('auth.register.email_label') }} <x-required-mark />
                </label>
                <input
                    id="email"
                    type="email"
                    wire:model="email"
                    required
                    autocomplete="username"
                    placeholder="{{ __('auth.register.email_placeholder') }}"
                    @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                    @class($inputClasses('email'))
                >
                @error('email')
                    <p id="email-error" class="text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-col gap-1.5">
                <label for="company_name" class="text-[13px] font-semibold text-ink">
                    {{ __('auth.register.company_name_label') }} <x-required-mark />
                </label>
                <input
                    id="company_name"
                    type="text"
                    wire:model="company_name"
                    required
                    autocomplete="organization"
                    placeholder="{{ __('auth.register.company_name_placeholder') }}"
                    @error('company_name') aria-invalid="true" aria-describedby="company_name-error" @enderror
                    @class($inputClasses('company_name'))
                >
                @error('company_name')
                    <p id="company_name-error" class="text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-col gap-1.5">
                <label for="country_id" class="text-[13px] font-semibold text-ink">
                    {{ __('auth.register.country_label') }} <x-required-mark />
                </label>
                <select
                    id="country_id"
                    wire:model="country_id"
                    required
                    aria-describedby="country_id-help @error('country_id') country_id-error @enderror"
                    @error('country_id') aria-invalid="true" @enderror
                    @class($inputClasses('country_id'))
                >
                    <option value="">{{ __('auth.register.country_placeholder_option') }}</option>
                    @foreach ($activeCountries as $country)
                        <option value="{{ $country->id }}">{{ $country->name }}</option>
                    @endforeach
                </select>
                <p id="country_id-help" class="text-xs text-slate-500">{{ __('auth.register.country_help') }}</p>
                @error('country_id')
                    <p id="country_id-error" class="text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-col gap-1.5">
                <label for="phone" class="text-[13px] font-semibold text-ink">
                    {{ __('auth.register.phone_label') }} <x-required-mark />
                    <span class="font-normal text-slate-500">{{ __('auth.register.phone_hint') }}</span>
                </label>
                <input
                    id="phone"
                    type="text"
                    wire:model="phone"
                    required
                    autocomplete="tel"
                    placeholder="{{ __('auth.register.phone_placeholder') }}"
                    @error('phone') aria-invalid="true" aria-describedby="phone-error" @enderror
                    @class($inputClasses('phone'))
                >
                @error('phone')
                    <p id="phone-error" class="text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            {{-- One Show/Hide toggle drives both password fields. The rules
            under the password come from x-auth.password-rules, which mirrors
            the app-wide policy (Password::defaults()). --}}
            <div class="flex flex-col gap-3.5" x-data="{ show: false, pw: '' }">
                <div class="flex flex-col gap-1.5">
                    <label for="password" class="text-[13px] font-semibold text-ink">
                        {{ __('auth.register.password_label') }} <x-required-mark />
                    </label>
                    <div @class([
                        'flex h-11 items-center rounded-lg border bg-white pr-1.5 pl-3 focus-within:ring-3',
                        'border-red-400 focus-within:border-red-500 focus-within:ring-red-500/15' => $errors->has('password'),
                        'border-slate-300 focus-within:border-brand-600 focus-within:ring-brand-600/15' => ! $errors->has('password'),
                    ])>
                        <input
                            id="password"
                            type="password"
                            x-bind:type="show ? 'text' : 'password'"
                            x-on:input="pw = $event.target.value"
                            wire:model="password"
                            required
                            autocomplete="new-password"
                            aria-describedby="password-rules @error('password') password-error @enderror"
                            @error('password') aria-invalid="true" @enderror
                            class="min-w-0 flex-1 border-0 bg-transparent p-0 text-[15px] text-ink focus:ring-0 focus:outline-none"
                        >
                        <button
                            type="button"
                            x-on:click="show = ! show"
                            x-bind:aria-label="show ? @js(__('auth.login.hide_password')) : @js(__('auth.login.show_password'))"
                            aria-label="{{ __('auth.login.show_password') }}"
                            aria-controls="password password_confirmation"
                            class="h-8 rounded-md px-2.5 text-[13px] font-semibold text-slate-600 hover:bg-slate-100 hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600"
                        >
                            <span x-text="show ? @js(__('auth.login.hide')) : @js(__('auth.login.show'))">{{ __('auth.login.show') }}</span>
                        </button>
                    </div>
                    <x-auth.password-rules />
                    {{-- Every unmet rule at once, not just the first. --}}
                    @error('password')
                        <ul id="password-error" class="flex flex-col gap-0.5 text-sm text-red-600">
                            @foreach ($errors->get('password') as $passwordError)
                                <li>{{ $passwordError }}</li>
                            @endforeach
                        </ul>
                    @enderror
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="password_confirmation" class="text-[13px] font-semibold text-ink">
                        {{ __('auth.register.confirm_password_label') }} <x-required-mark />
                    </label>
                    <input
                        id="password_confirmation"
                        type="password"
                        x-bind:type="show ? 'text' : 'password'"
                        wire:model="password_confirmation"
                        required
                        autocomplete="new-password"
                        @class($inputClasses('password_confirmation'))
                    >
                </div>
            </div>
        </div>

        <button
            type="submit"
            class="h-12 rounded-[10px] bg-brand-600 text-[15px] font-semibold text-white transition hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60"
            wire:loading.attr="disabled"
            wire:target="register"
        >
            {{ __('auth.register.submit') }}
        </button>

        <div class="flex items-start gap-2.5 rounded-[10px] bg-brand-50 px-3.5 py-3 text-[13px] leading-normal text-brand-700">
            <svg class="mt-px size-4 flex-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/><path d="m9 12 2 2 4-4"/></svg>
            <span>{{ __('auth.register.review_note') }}</span>
        </div>
    </form>
</div>
