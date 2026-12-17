{{--
    Shared footer for every notification email: tagline, copyright, the
    automated-message note, and footer links. A link is shown only when its
    target is configured -- Support needs config('mail.support_address')
    (MAIL_SUPPORT_ADDRESS); there are no Privacy/Terms pages yet, so no links
    for them rather than dead "#" hrefs.
--}}
@php($supportAddress = config('mail.support_address'))
<tr>
<td>
<table class="footer" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="content-cell" align="center">
<p class="footer-tagline">{{ __('mail.tagline') }}</p>
<p>{{ __('mail.copyright', ['year' => date('Y'), 'name' => __('app.name')]) }}</p>
<p>{{ __('mail.automated_notice', ['name' => __('app.name')]) }}</p>
@if ($supportAddress)
<p class="footer-links"><a href="mailto:{{ $supportAddress }}">{{ __('mail.links.support') }}</a></p>
@endif
@if (trim($slot) !== '')
{{ Illuminate\Mail\Markdown::parse($slot) }}
@endif
</td>
</tr>
</table>
</td>
</tr>
