{{-- The rest of a conversation. Expects $conversation, $folders, $user and $openUrl (email => address). --}}
@if ($conversation !== [])
    <div class="border-top">
        <div class="px-3 pt-3 pb-1 small fw-semibold text-body-secondary"><i class="bi bi-chat-left-text me-1"></i> Conversation ({{ count($conversation) + 1 }} emails)</div>
        <div class="mail-list border-top-0">
            @foreach ($conversation as $m)
                <div @class(['mail-row', 'unread' => ! $m->seen])>
                    <span></span>
                    <i class="bi {{ collect($folders)->firstWhere('path', $m->folder)?->icon() ?? 'bi-envelope' }} text-body-secondary"></i>
                    <div class="mail-sender">{{ $m->fromLabel() }}</div>
                    <a href="{{ $openUrl($m) }}" class="mail-line text-reset text-decoration-none stretched-link">
                        <span class="mail-subject">{{ $m->subject !== '' ? $m->subject : '(no subject)' }}</span>
                        @if ($m->preview !== '')<span class="mail-preview"> — {{ $m->preview }}</span>@endif
                    </a>
                    <span class="mail-clip">@if ($m->hasAttachments)<i class="bi bi-paperclip text-body-secondary"></i>@endif</span>
                    <time class="mail-date" datetime="{{ $m->date?->toIso8601String() }}">{{ \App\Support\Format::mailDate($m->date, $user) }}</time>
                </div>
            @endforeach
        </div>
    </div>
@endif
