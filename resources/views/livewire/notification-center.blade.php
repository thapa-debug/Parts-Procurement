{{-- Opening/closing is client-side only (Alpine x-show + transition): the
recent list is already rendered, so the panel never waits on a Livewire
round-trip. Mark-as-read / mark-all update in place optimistically -- the
unread look is driven by data-unread, which Alpine flips on click and the
server re-render then confirms -- never a spinner blanking the list. --}}
<div
    x-data="{
        open: false,
        markRead(row) { row.dataset.unread = 'false' },
        markAllRead() {
            $root.querySelectorAll('[data-unread]').forEach((row) => row.dataset.unread = 'false');
            $refs.badge?.classList.add('hidden');
        },
    }"
    x-on:click.outside="open = false"
    x-on:keydown.escape.window="open = false"
    class="relative"
>
    <button
        type="button"
        x-on:click="open = !open"
        :aria-expanded="open"
        aria-haspopup="true"
        aria-label="{{ __('notifications.center.bell_label') }}"
        class="relative inline-flex size-10 items-center justify-center rounded-full text-ink-muted transition hover:bg-canvas hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-brand"
    >
        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
        </svg>

        @if ($unreadCount > 0)
            {{-- §3.7: alert-badge count with a 2px white ring. --}}
            <span x-ref="badge" class="absolute right-1 top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-alert-badge px-1 text-[10px] font-semibold leading-none text-white ring-2 ring-white">
                {{ $unreadCount > 99 ? '99+' : $unreadCount }}
            </span>
        @endif
    </button>

    <div
        x-show="open"
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100 scale-100"
        x-transition:leave-end="opacity-0 scale-95"
        x-cloak
        class="absolute right-0 z-50 mt-2 w-80 origin-top-right rounded-md border border-line bg-surface shadow-lg"
    >
        <div class="flex items-center justify-between border-b border-line px-4 py-2.5">
            <span class="text-sm font-semibold text-ink">{{ __('notifications.center.heading') }}</span>

            @if ($unreadCount > 0)
                <button
                    type="button"
                    x-on:click="markAllRead()"
                    wire:click="markAllAsRead"
                    wire:loading.attr="disabled"
                    wire:target="markAllAsRead"
                    class="text-xs font-medium text-brand-700 transition-opacity hover:text-brand-800 disabled:cursor-default disabled:opacity-60"
                >
                    {{ __('notifications.center.mark_all_read_button') }}
                </button>
            @endif
        </div>

        <div class="max-h-96 overflow-y-auto">
            @forelse ($notifications as $notification)
                <button
                    type="button"
                    wire:key="notification-{{ $notification->id }}"
                    data-unread="{{ $notification->read_at === null ? 'true' : 'false' }}"
                    x-on:click="markRead($el)"
                    wire:click="markAsRead('{{ $notification->id }}')"
                    wire:loading.attr="disabled"
                    wire:target="markAsRead('{{ $notification->id }}')"
                    class="group block w-full border-b border-line px-4 py-3 text-left text-sm transition-colors duration-150 last:border-b-0 hover:bg-surface-muted disabled:cursor-default data-[unread=true]:bg-brand-50/70"
                >
                    <div class="flex items-start gap-2">
                        <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-transparent transition-colors group-data-[unread=true]:bg-brand-600" aria-hidden="true"></span>
                        {{-- §3.7 icon tile -- same scheme as the dashboard's Recent activity feed. --}}
                        <x-ui.event-icon :kind="$this->notificationKind($notification)" class="mr-1" />
                        <span class="min-w-0 flex-1">
                            <span class="block text-ink-muted group-data-[unread=true]:font-medium group-data-[unread=true]:text-ink">{{ $this->notificationText($notification) }}</span>
                            <span class="mt-0.5 block text-xs text-ink-muted">{{ $notification->created_at->diffForHumans() }}</span>
                        </span>
                    </div>
                </button>
            @empty
                <p class="px-4 py-8 text-center text-sm text-ink-muted">{{ __('notifications.center.empty') }}</p>
            @endforelse
        </div>
    </div>
</div>
