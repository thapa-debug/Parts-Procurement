@props(['url'])
{{--
    Full-width brand bar: the outer cell carries the colour edge to edge,
    the inner 600px table lines the name/tagline up with the body card.
    bgcolor + inline style duplicate the themes/default.css rule on purpose --
    Outlook ignores some inlined CSS backgrounds but honours bgcolor.
--}}
<tr>
<td class="header" bgcolor="#2954a6" style="background-color: #2954a6;">
<table class="header-inner" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="header-cell">
<a href="{{ $url }}" class="header-brand" style="color: #ffffff; text-decoration: none;">{!! trim($slot) !!}</a>
<p class="header-tagline">{{ __('mail.tagline') }}</p>
</td>
</tr>
</table>
</td>
</tr>
