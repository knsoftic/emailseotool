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
        </div>
    </div>
@endsection
