@extends('layouts.user')

@section('title', $template->name.' · Templates')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="text-break">{{ $template->name }}</h1>
            <p>Last changed {{ auth()->user()->localTime($template->updated_at)->format('d M Y, H:i') }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('marketing.templates.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Templates
            </a>
            <form method="POST" action="{{ route('marketing.templates.destroy', $template) }}"
                  data-confirm="Delete the template {{ $template->name }}? This cannot be undone.">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash me-1"></i> Delete</button>
            </form>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card">
                <div class="card-body p-4">
                    @include('user.marketing.templates._form', [
                        'action' => route('marketing.templates.update', $template),
                        'method' => 'PUT',
                    ])
                </div>
            </div>
        </div>

        <div class="col-xl-5">
            <div class="card">
                <div class="card-header d-flex flex-wrap align-items-center gap-2">
                    <span><i class="bi bi-eye me-1"></i> Preview</span>
                    <select class="form-select form-select-sm ms-auto w-auto" aria-label="Preview with" data-preview-contact
                            data-preview-url="{{ route('marketing.templates.preview', $template) }}">
                        <option value="">Sample data</option>
                        @foreach ($contacts as $contact)
                            <option value="{{ $contact->id }}">{{ $contact->domain }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="card-body">
                    <iframe class="mail-body-frame border rounded" title="Template preview" data-mail-frame data-preview-frame
                            sandbox="allow-same-origin"
                            src="{{ route('marketing.templates.preview', $template) }}"></iframe>
                    <div class="form-text mt-2">
                        Shows the saved version. Save to see your changes here.
                        @if ($contacts->isEmpty())
                            Add contacts to preview with their real data.
                        @endif
                    </div>
                </div>
            </div>

            <div class="card mt-3" id="test-email">
                <div class="card-header"><i class="bi bi-send-check me-1"></i> Send a test email to yourself</div>
                <div class="card-body">
                    @if ($accounts->isEmpty())
                        <div class="small text-body-secondary">None of your mailboxes can send email right now (disabled or SMTP off). Please ask the administrator.</div>
                    @else
                        <form method="POST" action="{{ route('marketing.templates.test', $template) }}" class="row g-2 align-items-end">
                            @csrf
                            <input type="hidden" name="contact" value="" data-test-contact>
                            <div class="col-sm">
                                <label class="form-label small mb-1" for="test-from">From</label>
                                <select id="test-from" name="email_account_id" class="form-select form-select-sm">
                                    @foreach ($accounts as $account)
                                        <option value="{{ $account->id }}">{{ $account->email }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-sm-auto">
                                <button type="submit" class="btn btn-sm btn-outline-primary w-100"><i class="bi bi-send me-1"></i> Send test</button>
                            </div>
                        </form>
                        <div class="form-text mt-2">
                            Goes to your login email, <strong class="text-break">{{ auth()->user()->email }}</strong>, filled in like the preview above (the saved version).
                            It counts as one email of your daily limit.
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
