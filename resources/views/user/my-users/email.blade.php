@extends('layouts.user')

@php
    $subject = $message->subject !== '' ? $message->subject : '(no subject)';
    $role = $current->role;
    $files = $message->fileAttachments();
    $listUrl = route('my-users.emails', [$user, $account->id, 'folder' => $current->path]);
@endphp

@section('title', $subject.' · '.$user->name)

@section('content')
    @include('user.my-users._header', ['title' => 'Emails'])

    <div class="card">
        <div class="mail-toolbar border-bottom">
            <a href="{{ $listUrl }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>{{ $role === 'inbox' ? 'Received' : $current->label() }}</a>
            <span class="small text-body-secondary text-break">{{ $account->email }}</span>
            @if ($role !== 'sent')
                <span class="ms-auto small text-body-secondary">
                    <i class="bi {{ $message->answered ? 'bi-reply-fill' : ($message->seen ? 'bi-envelope-open' : 'bi-envelope-fill') }} me-1" aria-hidden="true"></i>{{ $user->name }} {{ $message->answered ? 'answered this email' : ($message->seen ? 'opened this email, no answer yet' : 'has not opened this email yet') }}
                </span>
            @endif
        </div>

        <div class="card-body">
            {{-- Times in the time zone of the person who reads. --}}
            @include('user.mail.partials.message', [
                'user' => auth()->user(),
                'fileUrl' => fn ($file) => route('my-users.emails.attachment', [$user, $account->id, $message->uid, $file->index, 'folder' => $message->folder]),
            ])
        </div>

        @include('user.mail.partials.conversation', [
            'user' => auth()->user(),
            'openUrl' => fn ($m) => route('my-users.emails.show', [$user, $account->id, $m->uid, 'folder' => $m->folder]),
        ])
    </div>
@endsection
