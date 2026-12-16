{{--
    THROWAWAY: eyeball page for the shared UI components (/_ui, local
    environment only -- see routes/web.php). Delete once the components are
    in use on real pages. Dev-only, so its headings are plain text.
--}}
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>UI components</title>
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="min-h-screen bg-canvas text-ink antialiased">
        <main class="mx-auto flex max-w-[1360px] flex-col gap-5 px-6 pt-7 pb-12">
            <h1 class="text-2xl font-[650] tracking-[-0.02em]">UI components</h1>

            <x-ui.card>
                <h2 class="text-base font-[650]">Status pills: every status, every audience</h2>
                <table class="mt-4 w-full text-left text-sm tabular-nums">
                    <thead class="bg-[#fafbfc] text-xs font-semibold text-ink-muted">
                        <tr>
                            <th class="px-3 py-2">DB status</th>
                            <th class="px-3 py-2">Admin</th>
                            <th class="px-3 py-2">Admin (URL-sourced)</th>
                            <th class="px-3 py-2">Buyer</th>
                            <th class="px-3 py-2">Vendor (en)</th>
                            <th class="px-3 py-2">Vendor (ja)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (\App\Enums\RequestStatus::cases() as $status)
                            <tr class="border-b border-line-soft">
                                <td class="px-3 py-2.5 font-mono text-[13px]">{{ $status->value }}</td>
                                <td class="px-3 py-2.5"><x-ui.status-pill :status="$status" audience="admin" /></td>
                                <td class="px-3 py-2.5"><x-ui.status-pill :status="$status" audience="admin" url-sourced /></td>
                                <td class="px-3 py-2.5"><x-ui.status-pill :status="$status" audience="buyer" /></td>
                                <td class="px-3 py-2.5"><x-ui.status-pill :status="$status" audience="vendor" /></td>
                                <td class="px-3 py-2.5" lang="ja"><x-ui.status-pill :status="$status" audience="vendor" locale="ja" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="mt-3 text-xs text-ink-faint">An empty cell means that audience is never shown the status.</p>
            </x-ui.card>

            <x-ui.card>
                <h2 class="text-base font-[650]">Rank chips</h2>
                <div class="mt-4 flex flex-wrap items-center gap-6">
                    @foreach (\App\Enums\QualityRank::cases() as $rank)
                        <x-ui.rank-chip :rank="$rank" />
                    @endforeach
                </div>
                <div class="mt-4 flex flex-wrap items-center gap-6">
                    @foreach (\App\Enums\QualityRank::cases() as $rank)
                        <x-ui.rank-chip :rank="$rank" with-label />
                    @endforeach
                </div>
                <div class="mt-4 flex flex-wrap items-center gap-6" lang="ja">
                    @foreach (\App\Enums\QualityRank::cases() as $rank)
                        <x-ui.rank-chip :rank="$rank" with-label locale="ja" />
                    @endforeach
                </div>
            </x-ui.card>

            <x-ui.card>
                <h2 class="text-base font-[650]">Buttons</h2>
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <x-ui.button variant="primary">Primary</x-ui.button>
                    <x-ui.button variant="primary">
                        <x-slot:icon>
                            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3v10M3 8h10"/></svg>
                        </x-slot:icon>
                        New request
                    </x-ui.button>
                    <x-ui.button variant="secondary">Secondary</x-ui.button>
                    <x-ui.button variant="secondary" href="#">Secondary link</x-ui.button>
                    <x-ui.button variant="primary" disabled>Disabled</x-ui.button>
                </div>
            </x-ui.card>

            <x-ui.card class="max-w-md">
                <h2 class="text-base font-[650]">Fields</h2>
                <div class="mt-4 flex flex-col gap-4">
                    <x-ui.field label="Email" name="demo_email" type="email" placeholder="you@example.com" required />
                    <x-ui.field label="Password" name="demo_password" type="password" />
                    <x-ui.field label="Chassis number" name="demo_vin" class="font-mono" value="NT31-215440" />
                </div>
            </x-ui.card>

            <x-ui.card>
                <h2 class="text-base font-[650]">Type check</h2>
                <p class="mt-3 text-sm">Body 14/400. <span class="font-[550]">Weight 550.</span> <span class="font-[650]">Weight 650.</span> <span class="font-bold">Weight 700.</span></p>
                <p class="mt-1 font-mono text-[13px]">HP-24116 · NT31-215440</p>
                <p class="mt-1 text-sm" lang="ja">受信箱 · 未回答の打診はありません</p>
            </x-ui.card>
        </main>
    </body>
</html>
