{{-- Template form: name, subject with placeholders, and the Quill editor. --}}
@push('styles')
    <link rel="stylesheet" href="{{ asset('vendor/quill/quill.snow.css') }}">
    <style>
        .placeholder-list .dropdown-item code { color: inherit; }
        .placeholder-list { max-height: 320px; overflow-y: auto; }
    </style>
@endpush

@push('scripts')
    <script src="{{ asset('vendor/quill/quill.js') }}"></script>
    <script src="{{ \App\Support\Asset::url('js/template-editor.js') }}"></script>
@endpush

<form method="POST" action="{{ $action }}" data-template-form>
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div class="row g-3">
        <div class="col-12">
            <label for="name" class="form-label">Template name</label>
            <input id="name" type="text" name="name" value="{{ old('name', $template->name) }}" maxlength="120"
                   placeholder="Guest post pitch" @class(['form-control', 'is-invalid' => $errors->has('name')]) required>
            @error('name')
                <div class="invalid-feedback">{{ $message }}</div>
            @else
                <div class="form-text">Only you see this name.</div>
            @enderror
        </div>

        <div class="col-12">
            <div class="d-flex align-items-end justify-content-between gap-2 mb-2">
                <label for="subject" class="form-label mb-0">Subject</label>
                <div class="dropdown">
                    <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-braces me-1"></i> Insert placeholder
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end placeholder-list">
                        <li><h6 class="dropdown-header">Goes where the cursor was (subject or text)</h6></li>
                        @foreach ($placeholders as $key => $label)
                            @php($tag = '{'.'{'.$key.'}'.'}')
                            <li>
                                <button type="button" class="dropdown-item d-flex justify-content-between gap-3" data-insert-tag="{{ $tag }}">
                                    <code>{{ $tag }}</code>
                                    <span class="small text-body-secondary">{{ $label }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
            <input id="subject" type="text" name="subject" value="{{ old('subject', $template->subject) }}" maxlength="200"
                   placeholder="Guest post for @{{domain}}" data-subject
                   @class(['form-control', 'is-invalid' => $errors->has('subject')]) required>
            @error('subject') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="col-12">
            <label class="form-label" for="mail-editor">Email text</label>
            <input type="hidden" name="body" value="{{ old('body', $template->body) }}" data-body>
            <div @class(['rounded', 'border border-danger' => $errors->has('body')])>
                <div id="mail-editor" aria-label="Email text"></div>
            </div>
            <noscript><div class="alert alert-warning mt-2 mb-0">The editor needs JavaScript. Please turn it on to write templates.</div></noscript>
            @error('body')
                <div class="small text-danger mt-1">{{ $message }}</div>
            @else
                <div class="form-text">Placeholders are replaced for each contact, e.g. <code>Hi @{{name}},</code> becomes "Hi Alex,".</div>
            @enderror
        </div>

        <div class="col-12">
            <div class="border rounded p-3" data-spam-check data-spam-url="{{ route('marketing.templates.spam-check') }}">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <span class="fw-semibold"><i class="bi bi-shield-check me-1"></i> Spam check</span>
                    <x-help text="Looks at the subject and the text the way spam filters do, while you write. Only the content is checked: where an email lands also depends on the sending domain (SPF, DKIM, DMARC), its reputation and how many you send." />
                    <span class="ms-auto small text-body-secondary" data-spam-status aria-live="polite">Write a subject and some text to see the chance of landing in spam.</span>
                </div>
                <div class="d-none" data-spam-result>
                    <div class="d-flex align-items-center gap-3 mb-2">
                        <div class="fs-3 fw-bold lh-1" data-spam-chance>–</div>
                        <div class="flex-grow-1">
                            <div class="small fw-semibold mb-1" data-spam-label></div>
                            <div class="progress" style="height: 8px" role="progressbar" aria-label="Chance of landing in spam" aria-valuemin="0" aria-valuemax="100" data-spam-meter>
                                <div class="progress-bar" style="width: 0%"></div>
                            </div>
                        </div>
                    </div>
                    <ul class="list-unstyled small mb-2" data-spam-issues></ul>
                    <ul class="list-unstyled small mb-0 text-success-emphasis" data-spam-good></ul>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mt-4">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> Save template</button>
        <a href="{{ route('marketing.templates.index') }}" class="btn btn-outline-secondary" data-leave>Cancel</a>
    </div>
</form>
