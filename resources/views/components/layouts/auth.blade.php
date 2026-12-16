<!DOCTYPE html>
{{-- Full-bleed layout for the signed-out auth screens (login, register): a split
screen with the brand panel left and the form right. Unlike
layouts/app there is no header/nav/footer chrome -- the brand panel
carries the identity. Stacks on small screens, where the brand panel
shrinks to its logo + tagline. --}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title ?? __('app.name') }}</title>

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="min-h-screen bg-surface text-ink antialiased">
        <div class="flex min-h-screen flex-col lg:flex-row">
            {{-- $brandList comes from ->layoutData(['brandList' => ...]):
            'features' (login, the default) or 'steps' (register). --}}
            <x-auth.brand-panel :list="$brandList ?? 'features'" />

            <main class="relative flex flex-1 flex-col items-center justify-center px-5 pt-16 pb-20 sm:px-8 lg:px-14 lg:pt-20 lg:pb-12">
                {{ $slot }}
            </main>
        </div>

        @livewireScripts
    </body>
</html>
