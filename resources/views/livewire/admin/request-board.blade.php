{{--
    Admin request board (heiwa-design-system.md §3.5/§3.6). One card: the
    tab bar + search on top, then the rows as a grid, split into "Needs your
    action" (PartRequest::needsAdminAction()) and "Waiting on others".
    Every row is a link to the request. Status pills come from
    config/statuses.php via <x-ui.status-pill>.
--}}
@php
    // One column template for the header row and every request row.
    $columns = 'grid grid-cols-[minmax(128px,0.9fr)_minmax(150px,1.2fr)_minmax(170px,1.4fr)_minmax(140px,1.2fr)_150px_minmax(170px,1fr)_96px_20px] items-center gap-x-4 px-4';
@endphp

<div>
    <div>
        <h1 class="text-2xl font-[650] tracking-[-0.02em] text-ink">{{ __('admin.request_board.title') }}</h1>
        <p class="mt-1 text-sm text-ink-muted">
            {{ trans_choice('admin.request_board.needs_attention', $needsAttentionCount, ['count' => $needsAttentionCount]) }}
        </p>
    </div>

    <div class="mt-5 overflow-hidden rounded-card border border-line bg-surface">
        {{-- Tab bar + search (§3.6). No flex-wrap on the tabs -- a wrapped
        second row reads as broken; overflow-x is the fallback for whatever
        is too narrow to fit (mobile), so the row scrolls instead. --}}
        <div class="flex flex-col gap-2 border-b border-line px-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="-mb-px flex h-[46px] gap-1 overflow-x-auto text-sm">
                @foreach (['all', 'new', 'inquiring', 'quoted', 'order_confirmed', 'shipped', 'completed'] as $key)
                    <button
                        type="button"
                        wire:click="$set('tab', '{{ $key }}')"
                        @if ($tab === $key) aria-current="true" @endif
                        @class([
                            'flex shrink-0 items-center gap-1.5 whitespace-nowrap px-2.5 transition duration-150',
                            'font-semibold text-ink shadow-[inset_0_-2px_0_#2954a6]' => $tab === $key,
                            'font-medium text-ink-muted hover:text-ink' => $tab !== $key,
                        ])
                    >
                        {{ __('admin.request_board.tabs.'.$key) }}
                        <span @class([
                            'rounded-full px-1.5 py-0.5 text-xs tabular-nums',
                            'bg-brand-tint text-brand-deep' => $tab === $key,
                            'bg-[#f1f3f6] text-ink-muted' => $tab !== $key,
                        ])>{{ $tabCounts[$key] ?? 0 }}</span>
                    </button>
                @endforeach
            </div>

            {{-- Search pill: "/" focuses it from anywhere on the page
            (unless you're already typing in a field). --}}
            <div
                class="relative w-full pb-3 lg:max-w-xs lg:pb-0"
                x-data
                x-on:keydown.window="
                    if ($event.key !== '/' || $event.ctrlKey || $event.metaKey || $event.altKey) return;
                    const el = document.activeElement;
                    if (el && (['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName) || el.isContentEditable)) return;
                    $event.preventDefault();
                    $refs.search.focus();
                "
            >
                <svg class="pointer-events-none absolute top-[11px] left-3.5 size-4 text-ink-faint" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <circle cx="9" cy="9" r="5.5" /><path d="m13.5 13.5 3 3" stroke-linecap="round" />
                </svg>
                <input
                    x-ref="search"
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="{{ __('admin.request_board.search_placeholder') }}"
                    aria-label="{{ __('admin.request_board.search_label') }}"
                    aria-keyshortcuts="/"
                    class="h-[38px] w-full rounded-full border border-line-input bg-surface pr-10 pl-9 text-sm text-ink outline-none placeholder:text-ink-faint focus:border-brand focus:shadow-[0_0_0_3px_rgba(41,84,166,0.14)]"
                >
                <kbd class="pointer-events-none absolute top-[9px] right-3 rounded-[4px] border border-line bg-canvas px-1.5 font-mono text-[11px] leading-5 text-ink-faint" title="{{ __('admin.request_board.search_shortcut') }}">/</kbd>
            </div>
        </div>

        <div class="overflow-x-auto">
            <div class="min-w-[1120px]">
                {{-- Header row: 12/600 muted on #fafbfc. --}}
                <div class="{{ $columns }} border-b border-line-soft bg-[#fafbfc] py-2.5 text-xs font-semibold text-ink-muted">
                    <span>{{ __('admin.request_board.table.request') }}</span>
                    <span>{{ __('admin.request_board.table.buyer') }}</span>
                    <span>{{ __('admin.request_board.table.vehicle') }}</span>
                    <span>{{ __('admin.request_board.table.part') }}</span>
                    <span>{{ __('admin.request_board.table.vendor_quotes') }}</span>
                    <span>{{ __('admin.request_board.table.status') }}</span>
                    <span>{{ __('admin.request_board.table.updated') }}</span>
                    <span></span>
                </div>

                @foreach ($groups as $group => $rows)
                    @continue($rows->isEmpty())

                    @php
                        $isAction = $group === 'needs_action';
                    @endphp

                    {{-- Group header strip: warm when the admin must act. --}}
                    <div @class([
                        'flex items-center gap-2 border-b border-line-soft px-4 py-2 text-xs font-semibold',
                        'bg-[#fff4ea] text-[#9a3412]' => $isAction,
                        'bg-[#fafbfc] text-ink-muted' => ! $isAction,
                    ])>
                        <span @class(['size-1.5 rounded-full', 'bg-action' => $isAction, 'bg-[#8b95a3]' => ! $isAction]) aria-hidden="true"></span>
                        {{ __('admin.request_board.groups.'.$group) }}
                        <span class="font-medium tabular-nums opacity-70">{{ $rows->count() }}</span>
                    </div>

                    @foreach ($rows as $request)
                        @php
                            $invited = $request->invited_vendors_count;
                            $responded = $request->quotes_count + $request->no_stock_replies_count;
                            // Bar colour: green once a real quote is in, red when
                            // every invited vendor replied "no stock", else brand.
                            $barColour = match (true) {
                                $request->quotes_count > 0 => 'bg-success',
                                $invited > 0 && $responded >= $invited => 'bg-danger',
                                default => 'bg-brand',
                            };
                        @endphp

                        <a
                            href="{{ route('admin.requests.show', $request) }}"
                            wire:key="request-{{ $request->id }}"
                            class="{{ $columns }} border-b border-line-soft py-3 text-sm transition-colors last:border-b-0 hover:bg-canvas focus:outline-none focus-visible:bg-canvas focus-visible:shadow-[inset_3px_0_0_#2954a6]"
                        >
                            {{-- Request: mono code + received time. --}}
                            <span class="min-w-0">
                                <span @class(['block font-mono text-[13px] text-ink', 'font-semibold' => $isAction, 'font-medium' => ! $isAction])>{{ $request->request_code }}</span>
                                <span class="mt-0.5 block text-xs text-ink-faint tabular-nums">{{ $request->created_at->format('Y-m-d H:i') }}</span>
                            </span>

                            {{-- Buyer: company + country. --}}
                            <span class="min-w-0">
                                <span class="block truncate font-medium text-ink">{{ $request->buyer->company_name }}</span>
                                <span class="mt-0.5 block truncate text-xs text-ink-faint">{{ $request->buyer->country?->name }}</span>
                            </span>

                            {{-- Vehicle · Chassis: maker + model, mono VIN beneath. --}}
                            <span class="min-w-0">
                                <span class="block truncate text-ink">{{ trim(($request->maker?->name ?? '').' '.$request->car_model) }}</span>
                                <span class="mt-0.5 block truncate font-mono text-xs text-ink-faint">{{ $request->vin }}</span>
                            </span>

                            {{-- Part. --}}
                            <span class="min-w-0 truncate text-ink">{{ $request->part_name }}</span>

                            {{-- Vendor quotes: "X of Y responded" over a thin bar. --}}
                            <span class="min-w-0" @if ($invited > 0) title="{{ __('admin.request_board.quotes_received_title', ['quotes' => $request->quotes_count, 'invited' => $invited, 'no_stock' => $request->no_stock_replies_count]) }}" @endif>
                                @if ($invited > 0)
                                    <span class="block text-xs text-ink-muted tabular-nums">{{ __('admin.request_board.responded', ['responded' => $responded, 'invited' => $invited]) }}</span>
                                    <span class="mt-1.5 block h-1 overflow-hidden rounded-full bg-[#eceff3]" aria-hidden="true">
                                        <span class="block h-full rounded-full {{ $barColour }}" style="width: {{ min(100, (int) round($responded / $invited * 100)) }}%"></span>
                                    </span>
                                @else
                                    <span class="text-xs text-ink-faint">{{ __('admin.request_board.not_sent') }}</span>
                                @endif
                            </span>

                            {{-- Status pill (config-driven) + Free / URL badges. --}}
                            <span class="flex min-w-0 flex-wrap items-center gap-1.5">
                                <x-ui.status-pill :status="$request->adminBoardStatusKey()" audience="admin" :url-sourced="$request->is_url_sourced" />

                                {{-- is_free (CLAUDE.md §14 Phase 4 slice 5), set once the
                                buyer selects a free presented quote -- visible while
                                scanning the list, not only on the request page. --}}
                                @if ($request->is_free)
                                    <span class="inline-flex rounded-full bg-[#f1f3f6] px-2 py-[3px] text-xs font-semibold text-ink-muted">
                                        {{ __('admin.request_board.free_badge') }}
                                    </span>
                                @endif

                                {{-- Reference-URL flow: a `new` request with a URL can be
                                sourced directly (only while still `new`, the same
                                eligibility SetUrlPriceAction enforces); once it has
                                been, it reads URL-sourced, like the detail page. --}}
                                @if ($request->is_url_sourced)
                                    <span class="inline-flex rounded-full bg-brand-tint px-2 py-[3px] text-xs font-semibold text-brand-deep">
                                        {{ __('admin.request_board.url_sourced_badge') }}
                                    </span>
                                @elseif ($request->status === \App\Enums\RequestStatus::New && filled($request->reference_url))
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full border border-brand/30 px-2 py-[2px] text-xs font-semibold text-brand-deep"
                                        title="{{ __('admin.request_board.reference_url_badge_title') }}"
                                    >
                                        <svg class="size-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M12.232 4.232a2.5 2.5 0 0 1 3.536 3.536l-1.225 1.224a.75.75 0 0 0 1.061 1.06l1.224-1.224a4 4 0 0 0-5.656-5.656l-3 3a4 4 0 0 0 .225 5.865.75.75 0 0 0 .977-1.138 2.5 2.5 0 0 1-.142-3.667l3-3Z"/><path d="M11.603 7.963a.75.75 0 0 0-.977 1.138 2.5 2.5 0 0 1 .142 3.667l-3 3a2.5 2.5 0 0 1-3.536-3.536l1.225-1.224a.75.75 0 0 0-1.061-1.06l-1.224 1.224a4 4 0 1 0 5.656 5.656l3-3a4 4 0 0 0-.225-5.865Z"/></svg>
                                        {{ __('admin.request_board.reference_url_badge') }}
                                    </span>
                                @endif
                            </span>

                            {{-- Updated, relative (exact time on hover). --}}
                            <span class="text-xs text-ink-muted" title="{{ $request->updated_at->format('Y-m-d H:i') }}">{{ $request->updated_at->diffForHumans() }}</span>

                            <svg class="size-4 text-ink-faint" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m8 5 5 5-5 5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                        </a>
                    @endforeach
                @endforeach

                @if ($requests->isEmpty())
                    <p class="px-4 py-10 text-center text-sm text-ink-muted">
                        {{ $tab === 'all' ? __('admin.request_board.empty_all') : __('admin.request_board.empty') }}
                    </p>
                @endif
            </div>
        </div>
    </div>

    <div class="mt-4">
        {{ $requests->links() }}
    </div>
</div>
