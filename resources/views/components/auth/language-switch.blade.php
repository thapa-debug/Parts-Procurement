{{-- EN / 日本語 switch, top-right of the auth screens (login, register).
Visual only for now -- the app has no runtime locale switching yet
(English UI; only vendor email is Japanese). 日本語 is shown disabled
rather than as a button that does nothing. Positioned against the
layout's <main> (relative). --}}
<div class="absolute top-6 right-7 flex gap-0.5 rounded-lg bg-slate-100 p-[3px]" role="group" aria-label="{{ __('auth.login.language_label') }}">
    <span aria-current="true" class="flex h-7 items-center rounded-md bg-white px-2.5 text-xs font-semibold text-ink shadow-xs">EN</span>
    <span aria-disabled="true" title="{{ __('auth.login.language_coming_soon') }}" class="flex h-7 cursor-not-allowed items-center rounded-md px-2.5 text-xs text-slate-400" lang="ja">日本語</span>
</div>
