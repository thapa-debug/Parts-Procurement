{{--
    Published from laravel/framework (vendor:publish --tag=laravel-notifications).
    Branded: the greeting is the email's title (the h1 at the top of the body
    card). Every app notification sets one via ->greeting(notifications.mail.*.title);
    a framework notification that doesn't (e.g. the verification email) falls
    back to its subject line, and only then to Laravel's own "Hello!"/"Whoops!".
    The button-fallback subcopy is styled as small muted print at the bottom of
    the card (themes/default.css .subcopy), not a body paragraph.
--}}
<x-mail::message>
{{-- Title --}}
@if (! empty($greeting))
# {{ $greeting }}
@elseif (! empty($subject))
# {{ $subject }}
@elseif ($level === 'error')
# @lang('Whoops!')
@else
# @lang('Hello!')
@endif

{{-- Intro Lines --}}
@foreach ($introLines as $line)
{{ $line }}

@endforeach

{{-- Action Button --}}
@isset($actionText)
<?php
    $color = match ($level) {
        'success', 'error' => $level,
        default => 'primary',
    };
?>
<x-mail::button :url="$actionUrl" :color="$color">
{{ $actionText }}
</x-mail::button>
@endisset

{{-- Outro Lines --}}
@foreach ($outroLines as $line)
{{ $line }}

@endforeach

{{-- Salutation --}}
@if (! empty($salutation))
{{ $salutation }}
@else
@lang('Regards,')<br>
{{ __('app.name') }}
@endif

{{-- Subcopy --}}
@isset($actionText)
<x-slot:subcopy>
@lang(
    "If you're having trouble clicking the \":actionText\" button, copy and paste the URL below\n".
    'into your web browser:',
    [
        'actionText' => $actionText,
    ]
) <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
