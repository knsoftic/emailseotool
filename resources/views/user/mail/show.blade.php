@extends('user.mail.layout')

@php
    $role = $current?->role;
    $user = auth()->user();
    $subject = $message->subject !== '' ? $message->subject : '(no subject)';
    $listUrl = route('mail.index', [$account->id, 'folder' => $folder]);
    $here = request()->fullUrl();
    $composeArgs = fn (string $mode) => [$account->id, 'mode' => $mode, 'folder' => $message->folder, 'uid' => $message->uid];
    $recipientCount = count($message->to) + count($message->cc);
    $files = $message->fileAttachments();
@endphp

@section('title', $subject.' · Webmail')

@section('mail')
    <div class="card">
        {{-- Actions --}}
        <form method="POST" action="{{ route('mail.update', $account->id) }}">
            @csrf
            <input type="hidden" name="folder" value="{{ $message->folder }}">
            <input type="hidden" name="uids[]" value="{{ $message->uid }}">
            <input type="hidden" name="back" value="{{ $here }}">

            <div class="mail-toolbar border-bottom">
                <a href="{{ $listUrl }}" class="btn btn-sm btn-outline-secondary" title="Back to {{ $current?->label() ?? 'the list' }}">
                    <i class="bi bi-arrow-left"></i><span class="d-none d-sm-inline ms-1">{{ $current?->label() ?? 'Back' }}</span>
                </a>
                <span class="vr mx-1"></span>
                @if ($role !== 'archive' && ! in_array($role, ['spam', 'trash'], true))
                    <button class="btn btn-sm btn-outline-secondary" name="action" value="archive" title="Archive"><i class="bi bi-archive"></i><span class="d-none d-md-inline ms-1">Archive</span></button>
                @endif
                @if ($role === 'spam')
                    <button class="btn btn-sm btn-outline-secondary" name="action" value="notspam"><i class="bi bi-inbox me-1"></i>Not spam</button>
                @elseif ($role !== 'sent')
                    <button class="btn btn-sm btn-outline-secondary" name="action" value="spam" title="Report spam"><i class="bi bi-exclamation-octagon"></i><span class="d-none d-md-inline ms-1">Spam</span></button>
                @endif
                <button class="btn btn-sm btn-outline-secondary" name="action" value="delete" title="{{ in_array($role, ['trash', 'spam'], true) ? 'Delete for good' : 'Delete' }}"
                        @if (in_array($role, ['trash', 'spam'], true)) data-confirm-click="Delete this email for good? This cannot be undone." @endif>
                    <i class="bi bi-trash"></i><span class="d-none d-md-inline ms-1">{{ in_array($role, ['trash', 'spam'], true) ? 'Delete for good' : 'Delete' }}</span>
                </button>
                <button class="btn btn-sm btn-outline-secondary" name="action" value="unread" title="Mark as unread"><i class="bi bi-envelope"></i><span class="d-none d-md-inline ms-1">Mark unread</span></button>
                <button class="btn btn-sm btn-outline-secondary" name="action" value="{{ $message->flagged ? 'unstar' : 'star' }}" title="{{ $message->flagged ? 'Remove star' : 'Star' }}">
                    <i class="bi {{ $message->flagged ? 'bi-star-fill text-warning' : 'bi-star' }}"></i><span class="d-none d-md-inline ms-1">{{ $message->flagged ? 'Starred' : 'Star' }}</span>
                </button>
                @if (count($folders) > 1)
                    <div class="input-group input-group-sm w-auto">
                        <select name="target" class="form-select form-select-sm" aria-label="Move to folder">
                            @foreach ($folders as $f)
                                @continue($f->path === $message->folder || $f->role === 'drafts')
                                <option value="{{ $f->path }}">{{ $f->label() }}</option>
                            @endforeach
                        </select>
                        <button class="btn btn-outline-secondary" name="action" value="move">Move</button>
                    </div>
                @endif
            </div>
        </form>

        <div class="card-body">
            @include('user.mail.partials.message', [
                'fileUrl' => fn ($file) => route('mail.attachment', [$account->id, $message->uid, $file->index, 'folder' => $message->folder]),
            ])
        </div>

        @include('user.mail.partials.conversation', [
            'openUrl' => fn ($m) => route('mail.show', [$account->id, $m->uid, 'folder' => $m->folder]),
        ])
    </div>
@endsection
