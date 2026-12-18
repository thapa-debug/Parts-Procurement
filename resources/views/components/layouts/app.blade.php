<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title ?? __('app.name') }}</title>

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    {{-- A data-dense page (e.g. admin request detail) can opt into a wider
    container via ->layoutData(['wide' => true]); every other page uses the
    design system's ~1360px content width (heiwa-design-system.md §1.4).
    Header, banner and main share it so they stay aligned. --}}
    @php
        $containerWidth = ($wide ?? false) ? 'max-w-[96rem]' : 'max-w-[85rem]';
    @endphp
    <body class="min-h-screen bg-canvas font-sans text-ink antialiased">
        <x-toast-container />

        {{-- App shell top bar (heiwa-design-system.md §3.1): one shell for all
        three portals, the role chip and nav links switching on the role. --}}
        <header class="border-b border-line bg-surface">
            <div class="mx-auto flex min-h-15 {{ $containerWidth }} items-center justify-between gap-6 px-6 py-2.5">
                <div class="flex items-center gap-8">
                    <div class="flex items-center gap-2.5">
                        <span class="inline-flex size-7 shrink-0 items-center justify-center rounded-field bg-brand text-sm font-bold text-white" aria-hidden="true">H</span>
                        <span class="text-base font-[650] tracking-[-0.01em] text-ink">{{ __('app.name') }}</span>

                        @auth
                            @if (auth()->user()->isVendor())
                                {{-- VendorInbox board: the supplier side reads as a green portal chip. --}}
                                <span class="rounded-full bg-[#e2f4e8] px-2 py-0.5 text-xs font-semibold text-[#17603a]">
                                    {{ __('app.role_chip.vendor') }}
                                </span>
                            @else
                                <span class="rounded-full bg-brand-tint px-2 py-0.5 text-xs font-semibold text-brand-deep">
                                    {{ __('app.roles.'.auth()->user()->role->value) }}
                                </span>
                            @endif
                        @endauth
                    </div>

                    @auth
                        <nav class="flex items-center gap-1 text-sm">
                            {{-- Role-specific nav links (admin/buyer/vendor portals) are added here as each is built. --}}
                            @if (auth()->user()->isAdmin())
                                <x-nav-link :href="route('admin.dashboard')" :active="request()->routeIs('admin.dashboard')">
                                    {{ __('app.nav.dashboard') }}
                                </x-nav-link>
                                <x-nav-link :href="route('admin.requests.index')" :active="request()->routeIs('admin.requests.*')">
                                    {{ __('app.nav.requests') }}
                                </x-nav-link>
                                <x-nav-link :href="route('admin.vendors.index')" :active="request()->routeIs('admin.vendors.*')">
                                    {{ __('app.nav.vendors') }}
                                </x-nav-link>
                                <x-nav-link :href="route('admin.buyers.index')" :active="request()->routeIs('admin.buyers.*')">
                                    {{ __('app.nav.buyers') }}
                                </x-nav-link>
                                <x-nav-link :href="route('admin.settings')" :active="request()->routeIs('admin.settings')">
                                    {{ __('app.nav.settings') }}
                                </x-nav-link>
                            @elseif (auth()->user()->isBuyer())
                                <x-nav-link :href="route('buyer.requests.index')" :active="request()->routeIs('buyer.requests.index', 'buyer.requests.show', 'buyer.requests.checkout')">
                                    {{ __('app.nav.my_requests') }}
                                </x-nav-link>
                                <x-nav-link :href="route('buyer.requests.create')" :active="request()->routeIs('buyer.requests.create')">
                                    {{ __('app.nav.new_request') }}
                                </x-nav-link>
                                <x-nav-link :href="route('buyer.addresses.index')" :active="request()->routeIs('buyer.addresses.index')">
                                    {{ __('app.nav.my_addresses') }}
                                </x-nav-link>
                            @elseif (auth()->user()->isVendor())
                                <x-nav-link :href="route('vendor.inbox')" :active="request()->routeIs('vendor.inbox*')">
                                    {{ __('app.nav.inbox') }}
                                </x-nav-link>
                            @endif
                        </nav>
                    @endauth
                </div>

                @auth
                    @php
                        // Avatar initials: first letter of the first two words of the name.
                        $initials = \Illuminate\Support\Str::of(auth()->user()->name)
                            ->explode(' ')
                            ->filter()
                            ->take(2)
                            ->map(fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)))
                            ->implode('');
                    @endphp

                    <div class="flex items-center gap-4">
                        <livewire:notification-center />

                        <div class="flex items-center gap-2.5">
                            <span class="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-tint text-xs font-semibold text-brand-deep" aria-hidden="true">{{ $initials }}</span>
                            <div class="hidden flex-col leading-tight sm:flex">
                                <span class="text-[13px] font-semibold text-ink">{{ auth()->user()->name }}</span>
                                <span class="text-xs text-ink-faint">{{ __('app.roles.'.auth()->user()->role->value) }}</span>
                            </div>
                        </div>

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="rounded-field px-2 py-1.5 text-[13px] font-medium text-ink-muted transition hover:bg-canvas hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-brand">
                                {{ __('app.logout') }}
                            </button>
                        </form>
                    </div>
                @endauth
            </div>
        </header>

        @auth
            @unless (auth()->user()->hasVerifiedEmail())
                <div class="border-b border-[#f5dfae] bg-[#fff3d6]">
                    <div class="mx-auto flex {{ $containerWidth }} flex-wrap items-center justify-between gap-2 px-6 py-3 text-[13px] text-[#8a4b00]">
                        <span>{{ __('auth.verification.banner') }}</span>

                        <form method="POST" action="{{ route('verification.send') }}">
                            @csrf
                            <button type="submit" class="font-semibold underline hover:text-ink">
                                {{ __('auth.verification.resend_button') }}
                            </button>
                        </form>
                    </div>
                </div>
            @endunless
        @endauth

        {{-- Page content padding 28px 24px 48px (heiwa-design-system.md §1.4). --}}
        <main class="mx-auto {{ $containerWidth }} px-6 pt-7 pb-12">
            @if (session('status'))
                <div class="mb-5 flex items-start gap-2.5 rounded-card border border-[#bfe3cb] bg-[#e2f4e8] p-4 text-sm text-[#17603a]" role="status" data-flash="status">
                    <svg class="mt-px h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                    <span>{{ session('status') }}</span>
                </div>
            @endif

            {{-- A flashed problem after a redirect (e.g. a payment that
            couldn't be cancelled) -- the counterpart of 'status'. --}}
            @if (session('error'))
                <div class="mb-5 rounded-card border border-[#f5dfae] bg-[#fff3d6] p-4 text-sm text-[#8a4b00]" role="alert">
                    {{ session('error') }}
                </div>
            @endif

            {{ $slot }}
        </main>

        <footer class="border-t border-line py-6 text-center text-[13px] text-ink-faint">
            &copy; {{ now()->year }} {{ __('app.name') }}. {{ __('app.footer_rights') }}
        </footer>

        @livewireScripts
    </body>
</html>
