{{--
    Published from laravel/framework (vendor:publish --tag=laravel-mail) and
    branded for this app: config('app.name') swapped for __('app.name'),
    so the brand bar reads "Heiwa Parts" from our own lang file regardless
    of the APP_NAME env value -- the same source the web layout's <title>
    and header brand span already use. The brand bar (header.blade.php) and
    the footer's tagline/copyright/automated note/links (footer.blade.php)
    are built in those components from lang/*/mail.php, so the footer slot
    here is empty. Colours in themes/default.css match the app's light theme.
--}}
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
{{ __('app.name') }}
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer />
</x-slot:footer>
</x-mail::layout>
