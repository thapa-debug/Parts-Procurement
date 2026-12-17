{{-- Plain-text counterpart to html/message.blade.php -- same app.name swap and the same lang/*/mail.php footer content, see that file's comment. --}}
<x-mail::layout>
    {{-- Header --}}
    <x-slot:header>
        <x-mail::header :url="config('app.url')">
            {{ __('app.name') }}
        </x-mail::header>
    </x-slot:header>

    {{-- Body --}}
    {{ $slot }}

    {{-- Subcopy --}}
    @isset($subcopy)
        <x-slot:subcopy>
            <x-mail::subcopy>
                {{ $subcopy }}
            </x-mail::subcopy>
        </x-slot:subcopy>
    @endisset

    {{-- Footer --}}
    <x-slot:footer>
        {{-- Flush-left on purpose: this is plain text, indentation would show. --}}
        <x-mail::footer>
{{ __('mail.tagline') }}
{{ __('mail.copyright', ['year' => date('Y'), 'name' => __('app.name')]) }}
{{ __('mail.automated_notice', ['name' => __('app.name')]) }}
@if (config('mail.support_address'))
{{ __('mail.links.support') }}: {{ config('mail.support_address') }}
@endif
        </x-mail::footer>
    </x-slot:footer>
</x-mail::layout>
