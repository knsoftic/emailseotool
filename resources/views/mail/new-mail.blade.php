{{--
    New emails in the user's mailboxes (App\Notifications\NewMailWhileAway).
    No indented or blank lines inside the HTML below: the layout runs this
    through Markdown, and those would turn it into text or a code block.
    Senders and subjects are escaped twice (HTML and Markdown signs as
    entities), so a subject can never become a link.
--}}
@php
$safe = fn (?string $text) => strtr(htmlspecialchars((string) $text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8'), [
    '[' => '&#91;', ']' => '&#93;', '(' => '&#40;', ')' => '&#41;', '*' => '&#42;', '_' => '&#95;', '`' => '&#96;',
    '#' => '&#35;', '|' => '&#124;', '~' => '&#126;', '\\' => '&#92;', '"' => '&quot;', "'" => '&#39;',
]);
@endphp
<x-mail::message>
# {{ $greeting }}

{{ $intro }}

<table class="mail-list" width="100%" cellpadding="0" cellspacing="0" role="presentation">
@foreach ($emails as $email)
<tr>
<td class="mail-item">
<p class="mail-from">{!! $safe($email['from']) !!}</p>
<p class="mail-subject"><a href="{{ $email['url'] }}">{!! $safe($email['subject']) !!}</a></p>
<p class="mail-meta">To {!! $safe($email['account']) !!}@if ($email['at']) &nbsp;·&nbsp; {{ $email['at'] }}@endif</p>
</td>
</tr>
@endforeach
@if ($more > 0)
<tr>
<td class="mail-more">…and {{ $more }} more {{ $more === 1 ? 'email' : 'emails' }}.</td>
</tr>
@endif
</table>

<x-mail::button :url="$webmailUrl">
Open webmail
</x-mail::button>

<p class="note">{{ $why }} <a href="{{ $settingsUrl }}">Change this in Profile &amp; Settings</a>.</p>

<p class="salutation">— {{ config('app.name') }}</p>
</x-mail::message>
