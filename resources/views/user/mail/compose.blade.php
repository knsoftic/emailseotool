@extends('user.mail.layout')

@php
    $titles = ['new' => 'New email', 'reply' => 'Reply', 'replyall' => 'Reply all', 'forward' => 'Forward', 'draft' => 'Draft'];
    $mode = old('mode', $form['mode']);
    $heading = $form['draft_uid'] ? 'Draft' : ($titles[$mode] ?? 'New email');
    $showCc = filled(old('cc', $form['cc'])) || $errors->has('cc');
    $showBcc = filled(old('bcc', $form['bcc'])) || $errors->has('bcc');
    $maxMb = (int) config('webmail.attachments.max_total_mb');
    $maxFiles = (int) config('webmail.attachments.max_files');
    $oldKeep = old('keep');
@endphp

@section('title', $heading.' · Webmail')

@push('styles')
    <link rel="stylesheet" href="{{ asset('vendor/quill/quill.snow.css') }}">
@endpush

@push('scripts')
    <script src="{{ asset('vendor/quill/quill.js') }}"></script>
    <script src="{{ \App\Support\Asset::url('js/compose.js') }}"></script>
@endpush

@section('mail')
    <div class="card">
        <div class="card-header d-flex align-items-center gap-2">
            <i class="bi bi-pencil-square"></i> {{ $heading }}
            @if ($form['draft_uid'])
                <span class="small text-body-secondary ms-auto">Saved in Drafts</span>
            @endif
        </div>

        @if ($fromAccounts->isEmpty())
            <div class="empty-state"><i class="bi bi-envelope-slash"></i> None of your mailboxes is active, so no email can be sent.</div>
        @else
            <form method="POST" action="{{ route('mail.send', $account->id) }}" enctype="multipart/form-data" id="compose-form"
                  data-max-mb="{{ $maxMb }}" data-max-files="{{ $maxFiles }}" data-compose>
                @csrf
                @foreach (['mode', 'source_folder', 'source_uid', 'draft_uid', 'keep_folder', 'keep_uid'] as $field)
                    <input type="hidden" name="{{ $field }}" value="{{ old($field, $form[$field]) }}">
                @endforeach
                <input type="hidden" name="body" value="{{ old('body', $form['body']) }}" data-body>

                <div class="px-3">
                    <div class="compose-field">
                        <label for="c-from">From</label>
                        <select id="c-from" name="from" class="form-select @error('from') is-invalid @enderror">
                            @foreach ($fromAccounts as $a)
                                <option value="{{ $a->id }}" @selected((int) old('from', $form['from']) === $a->id)>{{ auth()->user()->name }} &lt;{{ $a->email }}&gt;</option>
                            @endforeach
                        </select>
                    </div>
                    @error('from')<div class="text-danger small py-1">{{ $message }}</div>@enderror

                    <div class="compose-field">
                        <label for="c-to">To</label>
                        <input type="text" id="c-to" name="to" value="{{ old('to', $form['to']) }}" class="form-control @error('to') is-invalid @enderror"
                               placeholder="name@example.com, another@example.com" autocomplete="off" @if ($mode === 'new' || $mode === 'forward') autofocus @endif>
                        <button type="button" @class(['btn btn-sm btn-link text-decoration-none', 'd-none' => $showCc]) data-reveal="#cc-row">Cc</button>
                        <button type="button" @class(['btn btn-sm btn-link text-decoration-none', 'd-none' => $showBcc]) data-reveal="#bcc-row">Bcc</button>
                    </div>
                    @error('to')<div class="text-danger small py-1">{{ $message }}</div>@enderror

                    <div @class(['compose-field', 'd-none' => ! $showCc]) id="cc-row">
                        <label for="c-cc">Cc</label>
                        <input type="text" id="c-cc" name="cc" value="{{ old('cc', $form['cc']) }}" class="form-control @error('cc') is-invalid @enderror" autocomplete="off">
                    </div>
                    @error('cc')<div class="text-danger small py-1">{{ $message }}</div>@enderror

                    <div @class(['compose-field', 'd-none' => ! $showBcc]) id="bcc-row">
                        <label for="c-bcc">Bcc</label>
                        <input type="text" id="c-bcc" name="bcc" value="{{ old('bcc', $form['bcc']) }}" class="form-control @error('bcc') is-invalid @enderror" autocomplete="off">
                    </div>
                    @error('bcc')<div class="text-danger small py-1">{{ $message }}</div>@enderror

                    <div class="compose-field">
                        <label for="c-subject">Subject</label>
                        <input type="text" id="c-subject" name="subject" value="{{ old('subject', $form['subject']) }}" class="form-control" maxlength="255">
                    </div>
                </div>

                <div class="p-3">
                    <div id="mail-editor" aria-label="Email text"></div>
                    <noscript><div class="alert alert-warning mt-2 mb-0">The editor needs JavaScript. Please turn it on to write emails.</div></noscript>
                    @error('body')<div class="text-danger small pt-1">{{ $message }}</div>@enderror

                    @if ($quote)
                        <details class="mt-3" @if ($mode === 'forward') open @endif>
                            <summary class="small text-body-secondary">{{ $mode === 'forward' ? 'Forwarded email' : 'Earlier conversation' }} (added below your text)</summary>
                            <iframe class="mail-body-frame border rounded mt-2" title="Quoted email" data-mail-frame sandbox="allow-same-origin"
                                    srcdoc="{{ '<!DOCTYPE html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; img-src data:"><style>body{margin:8px;font:14px/1.5 system-ui,sans-serif;color:#222;word-wrap:break-word}img{max-width:100%;height:auto}</style></head><body>'.preg_replace('/^(\s*<br>)+/', '', $quote).'</body></html>' }}"></iframe>
                        </details>
                    @endif

                    {{-- Attachments --}}
                    <div class="mt-3">
                        @if ($keep !== [])
                            <div class="d-flex flex-wrap gap-2 mb-2">
                                @foreach ($keep as $file)
                                    <label class="mail-attachment" title="Untick to leave this file out">
                                        <input type="checkbox" class="form-check-input m-0" name="keep[]" value="{{ $file->index }}" data-size="{{ $file->size }}"
                                               @checked($oldKeep === null || in_array((string) $file->index, (array) $oldKeep, true))>
                                        <i class="bi {{ $file->icon() }}"></i>
                                        <span class="min-w-0">
                                            <span class="d-block text-truncate small fw-semibold">{{ $file->filename }}</span>
                                            <span class="d-block small text-body-secondary">{{ \App\Support\Format::bytes($file->size) }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        @endif

                        <div class="d-flex flex-wrap gap-2 mb-2" data-file-list></div>

                        <label class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-paperclip me-1"></i> Attach files
                            <input type="file" name="attachments[]" multiple class="d-none" data-file-input>
                        </label>
                        <span class="small text-body-secondary ms-2" data-file-summary>Up to {{ $maxFiles }} files, {{ $maxMb }} MB together.</span>
                        @foreach ($errors->get('attachments*') as $messages)
                            @foreach ((array) $messages as $message)
                                <div class="text-danger small pt-1">{{ $message }}</div>
                            @endforeach
                        @endforeach
                    </div>
                </div>

                <div class="card-footer d-flex flex-wrap gap-2 align-items-center">
                    <button type="submit" name="action" value="send" class="btn btn-primary" data-busy="Sending…"><i class="bi bi-send me-1"></i> Send</button>
                    <button type="submit" name="action" value="draft" class="btn btn-outline-secondary" data-busy="Saving…"><i class="bi bi-file-earmark me-1"></i> Save draft</button>
                    @if ($form['draft_uid'])
                        <button type="submit" form="discard-draft" class="btn btn-link text-danger ms-auto"><i class="bi bi-trash me-1"></i> Delete draft</button>
                    @else
                        <a href="{{ route('mail.index', $account->id) }}" class="btn btn-link text-body-secondary ms-auto" data-discard>Discard</a>
                    @endif
                </div>
            </form>

            @if ($form['draft_uid'])
                <form method="POST" action="{{ route('mail.update', $account->id) }}" id="discard-draft" data-confirm="Delete this draft for good?">
                    @csrf
                    <input type="hidden" name="folder" value="{{ $form['keep_folder'] }}">
                    <input type="hidden" name="uids[]" value="{{ $form['draft_uid'] }}">
                    <input type="hidden" name="action" value="delete">
                </form>
            @endif
        @endif
    </div>
@endsection
