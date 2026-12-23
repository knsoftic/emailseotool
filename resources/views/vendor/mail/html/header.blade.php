@props(['url'])
@php($name = trim(strip_tags((string) $slot)) ?: config('app.name'))
<tr>
<td class="header">
<table class="brand" align="center" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="brand-mark" width="36" height="36" align="center" valign="middle">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</td>
<td class="brand-name" valign="middle"><a href="{{ $url }}">{{ $name }}</a></td>
</tr>
</table>
</td>
</tr>
