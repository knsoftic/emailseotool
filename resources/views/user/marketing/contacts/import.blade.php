@extends('layouts.user')

@section('title', 'Import contacts')

@section('content')
    <div class="page-header">
        <div>
            <h1>Import contacts</h1>
            <p>Add many websites at once: upload a CSV file, or copy rows from Excel / Google Sheets and paste them.</p>
        </div>
        <a href="{{ route('marketing.contacts.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Contacts
        </a>
    </div>

    @if (session('import_messages'))
        <div class="card mb-3">
            <div class="card-body">
                <div class="fw-semibold mb-2"><i class="bi bi-info-circle me-1"></i> Notes from the import</div>
                <ul class="small mb-0 ps-3">
                    @foreach (session('import_messages') as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-body p-4">
                    <form method="POST" action="{{ route('marketing.contacts.import.store') }}" enctype="multipart/form-data" data-import-form>
                        @csrf

                        <label for="file" class="form-label fw-semibold">CSV file</label>
                        <input id="file" type="file" name="file" accept=".csv,.txt,.tsv,text/csv,text/plain"
                               @class(['form-control', 'is-invalid' => $errors->has('file')])>
                        @error('file')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @else
                            <div class="form-text">Up to {{ $maxFileKb / 1024 }} MB and {{ number_format($maxRows) }} rows. In Excel: File → Save As → "CSV UTF-8".</div>
                        @enderror

                        <div class="d-flex align-items-center gap-2 my-3 text-body-secondary small">
                            <hr class="flex-grow-1 my-0"> or paste <hr class="flex-grow-1 my-0">
                        </div>

                        <label for="rows" class="form-label fw-semibold">Rows from Excel or Google Sheets</label>
                        <textarea id="rows" name="rows" rows="8" spellcheck="false" class="form-control font-monospace small"
                                  placeholder="website&#9;email&#9;DA&#9;price&#10;example.com&#9;editor@example.com&#9;45&#9;120">{{ old('rows') }}</textarea>
                        <div class="form-text">Select the cells including the header row, copy (Ctrl+C) and paste here (Ctrl+V).</div>

                        <div class="form-check mt-3">
                            <input class="form-check-input" type="checkbox" name="update_existing" value="1" id="update_existing" @checked(old('update_existing'))>
                            <label class="form-check-label" for="update_existing">Update contacts that already exist</label>
                            <div class="form-text mt-0">Off: a website you already have is skipped. On: its filled-in cells replace the saved values and new emails are added.</div>
                        </div>

                        <button type="submit" class="btn btn-primary mt-4" data-busy-text="Importing…">
                            <i class="bi bi-upload me-1"></i> Import
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card">
                <div class="card-body p-4">
                    <div class="fw-semibold mb-2">How the file should look</div>
                    <p class="small text-body-secondary">The first row holds the column names. Their order does not matter and other columns are ignored. Only <strong>website</strong> is required.</p>
                    <table class="table table-sm small mb-3">
                        <tbody>
                            <tr><td class="fw-semibold">website</td><td>example.com or a full URL (also: url, domain)</td></tr>
                            <tr><td class="fw-semibold">email</td><td>one or more, separated by commas or ;</td></tr>
                            <tr><td class="fw-semibold">name</td><td>contact person</td></tr>
                            <tr><td class="fw-semibold">category, niche</td><td>free text</td></tr>
                            <tr><td class="fw-semibold">DA, DR, SS</td><td>numbers 0–100 (SS = spam score)</td></tr>
                            <tr><td class="fw-semibold">performance</td><td>PageSpeed score 0–100</td></tr>
                            <tr><td class="fw-semibold">traffic</td><td>25000, 25,000 or 25k</td></tr>
                            <tr><td class="fw-semibold">price</td><td>120 or $120</td></tr>
                            <tr><td class="fw-semibold">link type</td><td>dofollow / nofollow</td></tr>
                            <tr><td class="fw-semibold">status</td><td>hot / warm / cold (empty = cold)</td></tr>
                            <tr><td class="fw-semibold">notes</td><td>free text</td></tr>
                        </tbody>
                    </table>
                    <a href="{{ route('marketing.contacts.sample') }}" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-download me-1"></i> Download a sample file
                    </a>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ \App\Support\Asset::url('js/contacts.js') }}"></script>
@endpush
