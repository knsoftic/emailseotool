@extends('layouts.user')

@section('title', $user->name.' · Emails')

@php
    $me = auth()->user();
    $sent = $current?->role === 'sent';
    $here = fn (array $query) => route('my-users.emails', array_merge([$user, $account?->id], array_filter($query)));
    $label = fn ($folder) => $folder->role === 'inbox' ? 'Received' : $folder->label();
    $title = $current === null ? 'Emails' : ($replies ? 'Replies' : $label($current));
    $keep = ['folder' => $current?->path, 'replies' => $replies ? 1 : null];
@endphp

@section('content')
    @include('user.my-users._header', ['title' => 'Emails'])

    @if ($accounts->isEmpty())
        <div class="card"><div class="empty-state"><i class="bi bi-envelope-at"></i>{{ $user->name }} has no mailbox yet.</div></div>
    @else
        <div class="card">
            <div class="p-3 border-bottom d-flex flex-wrap gap-3 align-items-center">
                @if ($accounts->count() > 1)
                    <div class="dropdown">
                        <button class="btn btn-outline-secondary dropdown-toggle text-break" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-envelope-at me-1"></i>{{ $account->email }}
                        </button>
                        <ul class="dropdown-menu">
                            @foreach ($accounts as $item)
                                <li>
                                    <a href="{{ route('my-users.emails', [$user, $item->id]) }}" @class(['dropdown-item text-break', 'active' => $item->is($account)])>
                                        {{ $item->email }}{{ $item->is_active ? '' : ' (off)' }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @else
                    <span class="fw-semibold text-break"><i class="bi bi-envelope-at me-1"></i>{{ $account->email }}</span>
                @endif

                @if ($current)
                    <form method="GET" action="{{ route('my-users.emails', [$user, $account->id]) }}" class="flex-grow-1" role="search" style="max-width: 520px">
                        <input type="hidden" name="folder" value="{{ $current->path }}">
                        @if ($replies) <input type="hidden" name="replies" value="1"> @endif
                        <div class="input-group">
                            <input type="search" name="q" value="{{ $search }}" maxlength="200" class="form-control" placeholder="Search in {{ $title }} (name, subject, text)" aria-label="Search in {{ $title }}">
                            <button class="btn btn-outline-secondary" type="submit"><i class="bi bi-search"></i><span class="visually-hidden">Search</span></button>
                        </div>
                    </form>
                @endif
            </div>

            @if ($error)
                <div class="p-3">
                    <div class="alert alert-warning mb-0 d-flex flex-wrap gap-2">
                        <i class="bi bi-exclamation-triangle"></i> <span>{{ $error }}</span>
                        <a href="{{ route('my-users.emails', [$user, $account->id]) }}" class="ms-auto">Try again</a>
                    </div>
                </div>
            @endif

            @if ($current)
                <nav class="px-3 pt-3 pb-2 d-flex flex-wrap gap-2" aria-label="Folders">
                    @foreach ($folders as $folder)
                        @php
                            $open = ! $replies && $folder->path === $current->path;
                        @endphp
                        <a href="{{ $here(['folder' => $folder->path]) }}" @class(['btn btn-sm', 'btn-primary' => $open, 'btn-outline-secondary' => ! $open]) @if ($open) aria-current="page" @endif>
                            <i class="bi {{ $folder->icon() }} me-1"></i>{{ $label($folder) }} <span class="tabular">{{ number_format($folder->total) }}</span>
                        </a>
                        @if ($folder->role === 'inbox')
                            <a href="{{ $here(['folder' => $folder->path, 'replies' => 1]) }}" @class(['btn btn-sm', 'btn-primary' => $replies, 'btn-outline-secondary' => ! $replies]) @if ($replies) aria-current="page" @endif>
                                <i class="bi bi-reply-all me-1"></i>Replies
                            </a>
                        @endif
                    @endforeach
                </nav>

                <div class="px-3 pb-2 d-flex flex-wrap gap-2 align-items-center small text-body-secondary border-bottom">
                    <span>
                        @if ($search !== '')
                            {{ number_format($page->total) }} found for "{{ $search }}". <a href="{{ $here($keep) }}">Clear search</a>
                        @elseif ($replies)
                            Only emails that answer another one.
                        @elseif ($sent)
                            Open an email to see whether it was delivered.
                        @else
                            Bold: {{ $user->name }} has not opened it yet. <i class="bi bi-reply-fill" aria-hidden="true"></i> answered.
                        @endif
                    </span>
                    @if ($page->total > 0)
                        <span class="ms-auto tabular">{{ number_format($page->from()) }}–{{ number_format($page->to()) }} of {{ number_format($page->total) }}</span>
                    @endif
                    @if ($page->lastPage() > 1)
                        <div class="btn-group btn-group-sm">
                            <a href="{{ $page->page > 1 ? $here($keep + ['q' => $search, 'page' => $page->page - 1]) : '#' }}" @class(['btn btn-outline-secondary', 'disabled' => $page->page <= 1]) aria-label="Newer"><i class="bi bi-chevron-left"></i></a>
                            <a href="{{ $page->page < $page->lastPage() ? $here($keep + ['q' => $search, 'page' => $page->page + 1]) : '#' }}" @class(['btn btn-outline-secondary', 'disabled' => $page->page >= $page->lastPage()]) aria-label="Older"><i class="bi bi-chevron-right"></i></a>
                        </div>
                    @endif
                </div>

                <div class="mail-list border-top-0" role="list">
                    @forelse ($page->messages as $m)
                        @php
                            $hidden = $isHidden($m);
                            $new = ! $sent && ! $m->seen;
                            [$icon, $state] = match (true) {
                                $hidden => ['bi-lock', 'Not shown'],
                                $sent => ['bi-send', 'Sent'],
                                $m->answered => ['bi-reply-fill', 'Answered'],
                                $new => ['bi-envelope-fill', 'Not opened yet'],
                                default => ['bi-envelope-open', 'Opened'],
                            };
                        @endphp
                        <div @class(['mail-row mail-row-plain', 'unread' => $new]) role="listitem">
                            <span class="mail-star" title="{{ $state }}"><i class="bi {{ $icon }}" aria-hidden="true"></i><span class="visually-hidden">{{ $state }}</span></span>
                            <div class="mail-sender" title="{{ $sent ? implode(', ', array_column($m->to, 'email')) : $m->fromEmail }}">{{ $sent ? 'To: '.$m->toLabel() : $m->fromLabel() }}</div>
                            @if ($hidden)
                                <span class="mail-line text-body-secondary">Not shown: emails from {{ config('app.name') }} itself can hold a password or a login link.</span>
                            @else
                                <a href="{{ route('my-users.emails.show', [$user, $account->id, $m->uid, 'folder' => $m->folder]) }}" class="mail-line text-reset text-decoration-none stretched-link">
                                    <span class="mail-subject">{{ $m->subject !== '' ? $m->subject : '(no subject)' }}</span>
                                    @if ($m->preview !== '')<span class="mail-preview"> — {{ $m->preview }}</span>@endif
                                </a>
                            @endif
                            <span class="mail-clip">@if ($m->hasAttachments)<i class="bi bi-paperclip text-body-secondary" title="Has attachments"></i><span class="visually-hidden">Has attachments</span>@endif</span>
                            <time class="mail-date" datetime="{{ $m->date?->toIso8601String() }}" title="{{ $m->date ? $me->localTime($m->date)->format('D, j M Y H:i') : '' }}">{{ \App\Support\Format::mailDate($m->date, $me) }}</time>
                        </div>
                    @empty
                        <div class="empty-state">
                            <i class="bi {{ $search !== '' ? 'bi-search' : ($replies ? 'bi-reply-all' : $current->icon()) }}"></i>
                            {{ $search !== '' ? 'No emails match this search.' : ($replies ? 'No replies yet.' : 'No emails here.') }}
                        </div>
                    @endforelse
                </div>
            @endif
        </div>

        <p class="small text-body-secondary mt-2 mb-0">Only for reading: nothing here marks an email as opened, answers or deletes it. Drafts and Trash are not shown.</p>
    @endif
@endsection
