@extends('user.mail.layout')

@php
    $starred = \App\Http\Controllers\User\WebmailController::STARRED;
    $role = $current?->role;
    $title = $folder === $starred ? 'Starred' : ($current?->label() ?? 'Folder not found');
    $showsRecipients = in_array($role, ['sent', 'drafts'], true);
    $crossFolder = $folder === $starred || ($search !== null && $allFolders);
    $draftsPath = collect($folders)->firstWhere('role', 'drafts')?->path;
    $searching = $search !== null;
    $searchQuery = request()->only(['q', 'from', 'subject', 'body', 'since', 'until', 'unread', 'in']);
    $advancedOpen = collect(['from', 'subject', 'body', 'since', 'until', 'unread'])->contains(fn ($k) => filled(request($k)));
@endphp

@section('title', $title.' · Webmail')

@section('mail')
    <div class="card">
        {{-- Search --}}
        <form method="GET" action="{{ route('mail.index', $account->id) }}" class="p-3 border-bottom" role="search">
            <input type="hidden" name="folder" value="{{ $folder }}">
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-search"></i></span>
                <input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Search in {{ $title }} (sender, subject, text)" aria-label="Search mail">
                <button class="btn btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#advanced-search" aria-expanded="{{ $advancedOpen ? 'true' : 'false' }}" title="More search options">
                    <i class="bi bi-sliders"></i><span class="visually-hidden">More search options</span>
                </button>
                <button class="btn btn-primary" type="submit">Search</button>
            </div>
            <div @class(['collapse', 'show' => $advancedOpen]) id="advanced-search">
                <div class="row g-2 mt-1">
                    <div class="col-md-4">
                        <label class="form-label small mb-1" for="s-from">From (name or email)</label>
                        <input type="text" id="s-from" name="from" value="{{ request('from') }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small mb-1" for="s-subject">Subject</label>
                        <input type="text" id="s-subject" name="subject" value="{{ request('subject') }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small mb-1" for="s-body">Words in the email</label>
                        <input type="text" id="s-body" name="body" value="{{ request('body') }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small mb-1" for="s-since">From date</label>
                        <input type="date" id="s-since" name="since" value="{{ request('since') }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small mb-1" for="s-until">To date</label>
                        <input type="date" id="s-until" name="until" value="{{ request('until') }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6 d-flex align-items-end gap-3 flex-wrap">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="unread" value="1" id="s-unread" @checked(request()->boolean('unread'))>
                            <label class="form-check-label small" for="s-unread">Unread only</label>
                        </div>
                        @if ($folder !== $starred)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="in" value="all" id="s-all" @checked($allFolders)>
                                <label class="form-check-label small" for="s-all">All folders (not Spam, Trash)</label>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </form>

        @if ($page !== null)
            {{-- Toolbar for selected emails --}}
            <form method="POST" action="{{ route('mail.update', $account->id) }}" id="mail-list-form" data-mail-list>
                @csrf
                <input type="hidden" name="folder" value="{{ $folder }}">
                <input type="hidden" name="back" value="{{ request()->fullUrl() }}">

                <div class="mail-toolbar border-bottom">
                    <input class="form-check-input m-0 me-1" type="checkbox" data-select-all aria-label="Select all on this page" @disabled($page->messages === [])>

                    <div class="flex-wrap gap-1 d-none" data-bulk-actions>
                        @if (! $crossFolder)
                            @if ($role === 'spam')
                                <button class="btn btn-sm btn-outline-secondary" name="action" value="notspam"><i class="bi bi-inbox me-1"></i>Not spam</button>
                            @elseif (! in_array($role, ['archive', 'drafts', 'trash'], true))
                                <button class="btn btn-sm btn-outline-secondary" name="action" value="archive"><i class="bi bi-archive me-1"></i>Archive</button>
                            @endif
                            @if (! in_array($role, ['spam', 'drafts', 'sent'], true))
                                <button class="btn btn-sm btn-outline-secondary" name="action" value="spam"><i class="bi bi-exclamation-octagon me-1"></i>Spam</button>
                            @endif
                            <button class="btn btn-sm btn-outline-secondary" name="action" value="delete"
                                    @if (in_array($role, ['trash', 'spam', 'drafts'], true)) data-confirm-click="Delete the selected emails for good? This cannot be undone." @endif>
                                <i class="bi bi-trash me-1"></i>{{ in_array($role, ['trash', 'spam', 'drafts'], true) ? 'Delete for good' : 'Delete' }}
                            </button>
                        @endif
                        <button class="btn btn-sm btn-outline-secondary" name="action" value="read"><i class="bi bi-envelope-open me-1"></i>Read</button>
                        <button class="btn btn-sm btn-outline-secondary" name="action" value="unread"><i class="bi bi-envelope me-1"></i>Unread</button>
                        <button class="btn btn-sm btn-outline-secondary" name="action" value="star"><i class="bi bi-star me-1"></i>Star</button>
                        <button class="btn btn-sm btn-outline-secondary" name="action" value="unstar"><i class="bi bi-star-half me-1"></i>Unstar</button>
                        @if (! $crossFolder && count($folders) > 1)
                            <div class="input-group input-group-sm w-auto">
                                <select name="target" class="form-select form-select-sm" aria-label="Move to folder">
                                    @foreach ($folders as $f)
                                        @continue(($current && $f->path === $current->path) || $f->role === 'drafts')
                                        <option value="{{ $f->path }}">{{ $f->label() }}</option>
                                    @endforeach
                                </select>
                                <button class="btn btn-outline-secondary" name="action" value="move">Move</button>
                            </div>
                        @endif
                    </div>

                    <div class="ms-auto small text-body-secondary tabular" data-list-count>
                        @if ($page->total > 0)
                            {{ number_format($page->from()) }}–{{ number_format($page->to()) }} of {{ number_format($page->total) }}{{ $page->capped ? '+' : '' }}
                        @endif
                    </div>
                    @if ($page->lastPage() > 1)
                        <div class="btn-group btn-group-sm">
                            <a href="{{ $page->page > 1 ? request()->fullUrlWithQuery(['page' => $page->page - 1]) : '#' }}" @class(['btn btn-outline-secondary', 'disabled' => $page->page <= 1]) aria-label="Newer"><i class="bi bi-chevron-left"></i></a>
                            <a href="{{ $page->page < $page->lastPage() ? request()->fullUrlWithQuery(['page' => $page->page + 1]) : '#' }}" @class(['btn btn-outline-secondary', 'disabled' => $page->page >= $page->lastPage()]) aria-label="Older"><i class="bi bi-chevron-right"></i></a>
                        </div>
                    @endif
                </div>

                @if ($searching)
                    <div class="px-3 py-2 small border-bottom bg-body-tertiary d-flex align-items-center gap-2">
                        <i class="bi bi-search"></i>
                        <span>{{ number_format($page->total) }}{{ $page->capped ? '+' : '' }} result(s){{ $allFolders ? ' in all folders' : ' in '.$title }}.</span>
                        <a href="{{ route('mail.index', [$account->id, 'folder' => $folder]) }}" class="ms-auto">Clear search</a>
                    </div>
                @endif
                @if ($page->capped)
                    <div class="px-3 py-2 small border-bottom text-body-secondary">Showing the newest {{ number_format(config('webmail.cross_folder_limit')) }} matches. Narrow the search to see older ones.</div>
                @endif

                <div class="mail-list" role="list">
                    @forelse ($page->messages as $m)
                        @php
                            $url = $m->folder === $draftsPath
                                ? route('mail.compose', [$account->id, 'mode' => 'draft', 'folder' => $m->folder, 'uid' => $m->uid])
                                : route('mail.show', [$account->id, $m->uid, 'folder' => $m->folder]);
                            $who = $showsRecipients ? 'To: '.$m->toLabel() : $m->fromLabel();
                        @endphp
                        <div @class(['mail-row', 'unread' => ! $m->seen]) role="listitem">
                            <label class="mail-check">
                            <input class="form-check-input m-0" type="checkbox" data-select-row
                                   @if ($crossFolder) name="items[]" value="{{ $m->uid }}:{{ $m->folder }}" @else name="uids[]" value="{{ $m->uid }}" @endif
                                   aria-label="Select email from {{ $who }}">
                            </label>
                            <button type="button" @class(['mail-star', 'on' => $m->flagged]) data-star="{{ $m->flagged ? 'unstar' : 'star' }}"
                                    data-uid="{{ $m->uid }}" data-folder="{{ $m->folder }}" title="{{ $m->flagged ? 'Remove star' : 'Star' }}">
                                <i class="bi {{ $m->flagged ? 'bi-star-fill' : 'bi-star' }}"></i><span class="visually-hidden">{{ $m->flagged ? 'Remove star' : 'Star' }}</span>
                            </button>
                            <div class="mail-sender" title="{{ $showsRecipients ? implode(', ', array_column($m->to, 'email')) : $m->fromEmail }}">
                                {{ $who }}
                                @if ($m->draft)<span class="text-danger small ms-1">Draft</span>@endif
                            </div>
                            <a href="{{ $url }}" class="mail-line text-reset text-decoration-none stretched-link">
                                @if ($crossFolder)
                                    <span class="badge bg-body-tertiary text-body border fw-normal me-1">{{ collect($folders)->firstWhere('path', $m->folder)?->label() ?? $m->folder }}</span>
                                @endif
                                @if ($m->answered)<i class="bi bi-reply text-body-secondary me-1" title="Replied"></i>@endif
                                <span class="mail-subject">{{ $m->subject !== '' ? $m->subject : '(no subject)' }}</span>
                                @if ($m->preview !== '')
                                    <span class="mail-preview"> — {{ $m->preview }}</span>
                                @endif
                            </a>
                            <span class="mail-clip">@if ($m->hasAttachments)<i class="bi bi-paperclip text-body-secondary" title="Has attachments"></i><span class="visually-hidden">Has attachments</span>@endif</span>
                            <time class="mail-date" datetime="{{ $m->date?->toIso8601String() }}" title="{{ $m->date ? auth()->user()->localTime($m->date)->format('D, j M Y H:i') : '' }}">
                                {{ \App\Support\Format::mailDate($m->date, auth()->user()) }}
                            </time>
                        </div>
                    @empty
                        <div class="empty-state">
                            <i class="bi {{ $searching ? 'bi-search' : ($current?->icon() ?? 'bi-star') }}"></i>
                            @if ($searching)
                                No emails match this search.
                            @elseif ($folder === $starred)
                                No starred emails. Star an email to find it here quickly.
                            @else
                                {{ $title }} is empty.
                            @endif
                        </div>
                    @endforelse
                </div>
            </form>

            @if ($page->lastPage() > 1)
                <div class="d-flex justify-content-end p-3 small text-body-secondary">
                    Page {{ $page->page }} of {{ $page->lastPage() }}
                </div>
            @endif

            {{-- Star / unstar one email without leaving the list. --}}
            <form method="POST" action="{{ route('mail.update', $account->id) }}" id="mail-star-form" hidden>
                @csrf
                <input type="hidden" name="folder">
                <input type="hidden" name="uids[]">
                <input type="hidden" name="action">
                <input type="hidden" name="back" value="{{ request()->fullUrl() }}">
            </form>
        @elseif (empty($error))
            <div class="empty-state"><i class="bi bi-envelope-exclamation"></i> The mailbox could not be opened.</div>
        @endif
    </div>
@endsection
