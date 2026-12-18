@extends('layouts.user')

@section('title', 'Import contacts')

@section('content')
    <div class="page-header">
        <div>
            <h1>Import contacts</h1>
            <p>Add many websites at once from any Excel sheet, CSV or text file. The system reads it, works out each column and shows it to you to check before anything is saved.</p>
        </div>
        <a href="{{ route('marketing.contacts.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Contacts
        </a>
    </div>

    @if ($waiting)
        <div class="alert alert-info d-flex flex-wrap align-items-center gap-2" role="status">
            <i class="bi bi-hourglass-split"></i>
            <div class="me-auto">A file is waiting for you to check it: <strong>{{ $waiting->filename ?? 'pasted rows' }}</strong> ({{ number_format(count($waiting->rows)) }} rows). Uploading another file replaces it.</div>
            <a href="{{ route('marketing.contacts.import.review') }}" class="btn btn-sm btn-primary">Continue checking</a>
        </div>
    @endif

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

    <div class="card mb-3 import-steps">
        <div class="card-body p-4">
            <div class="row g-3 align-items-center">
                <div class="col-lg-8">
                    <ol class="import-steps-list mb-0">
                        <li><strong>Upload any file</strong> (Excel, CSV or text) or paste rows. Your own sheet is fine; the sample sheet shows the columns we know.</li>
                        <li><strong>Check it:</strong> the system works out each column (Web Link, Email, DA, Price…). Change a column or fix a cell if needed. Other columns can be kept as your own fields.</li>
                        <li><strong>Press Import.</strong> Only then are the contacts saved.</li>
                    </ol>
                </div>
                <div class="col-lg-4 d-flex flex-wrap gap-2 justify-content-lg-end">
                    <a href="{{ route('marketing.contacts.sample') }}" class="btn btn-primary">
                        <i class="bi bi-file-earmark-spreadsheet me-1"></i> Download sample sheet
                    </a>
                    <a href="{{ route('marketing.contacts.sample-csv') }}" class="btn btn-outline-secondary" title="The same sample as CSV, e.g. for Google Sheets">CSV</a>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-body p-4">
                    <form method="POST" action="{{ route('marketing.contacts.import.store') }}" enctype="multipart/form-data" data-import-form>
                        @csrf

                        <label for="file" class="form-label fw-semibold">Excel, CSV or text file</label>
                        <input id="file" type="file" name="file" accept=".xlsx,.csv,.txt,.tsv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv,text/plain"
                               @class(['form-control', 'is-invalid' => $errors->has('file')])>
                        @error('file')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @else
                            <div class="form-text">Excel (.xlsx), CSV or text (.txt), up to {{ $maxFileKb / 1024 }} MB and {{ number_format($maxRows) }} rows. Any columns, in any order.</div>
                        @enderror

                        <div class="d-flex align-items-center gap-2 my-3 text-body-secondary small">
                            <hr class="flex-grow-1 my-0"> or paste <hr class="flex-grow-1 my-0">
                        </div>

                        <label for="rows" class="form-label fw-semibold">Rows from Excel or Google Sheets, or any text</label>
                        <textarea id="rows" name="rows" rows="8" spellcheck="false" class="form-control font-monospace small"
                                  placeholder="Web Name&#9;Web Link&#9;DA&#9;Price&#9;Email 1&#10;Tech Today&#9;techtoday.com&#9;45&#9;120&#9;editor@techtoday.com">{{ old('rows') }}</textarea>
                        <div class="form-text">Copy cells (with the header row if there is one) and paste here, or paste text such as an email with websites and addresses in it.</div>

                        <div class="form-check mt-3">
                            <input class="form-check-input" type="checkbox" name="update_existing" value="1" id="update_existing" @checked(old('update_existing'))>
                            <label class="form-check-label" for="update_existing">Update contacts that already exist</label>
                            <div class="form-text mt-0">Off: a website you already have is skipped. On: its filled-in cells replace the saved values and new emails are added.</div>
                        </div>

                        <button type="submit" class="btn btn-primary mt-4" data-busy-text="Reading…">
                            <i class="bi bi-magic me-1"></i> Read and check
                        </button>
                        <div class="form-text">Nothing is saved yet: you see the result first.</div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card">
                <div class="card-body p-4">
                    <div class="fw-semibold mb-2">Columns the system knows</div>
                    <p class="small text-body-secondary">Names like these are matched by themselves (also "Domain Authority", "Guest post price", "Contact email"…). Without names, columns are guessed from their values. Only a <strong>web link</strong> is needed; it can also come from the email address.</p>
                    <table class="table table-sm small mb-0">
                        <tbody>
                            <tr><td class="fw-semibold text-nowrap">Web Name</td><td>the site's name, e.g. Tech Today</td></tr>
                            <tr><td class="fw-semibold text-nowrap">Web Link</td><td>example.com or a full URL (also: website, url, domain)</td></tr>
                            <tr><td class="fw-semibold text-nowrap">Type</td><td>Guest post / Link insertion / Both (GP, LI work too)</td></tr>
                            <tr><td class="fw-semibold text-nowrap">DA, DR, SS</td><td>numbers 0–100 (SS = spam score)</td></tr>
                            <tr><td class="fw-semibold text-nowrap">Price</td><td>120 or $120; empty if not told yet</td></tr>
                            <tr><td class="fw-semibold text-nowrap">Traffic</td><td>25000, 25,000 or 25k</td></tr>
                            <tr><td class="fw-semibold text-nowrap">Dofollow / Nofollow</td><td>Dofollow or Nofollow (DF / NF)</td></tr>
                            <tr><td class="fw-semibold text-nowrap">Niche</td><td>
                                @if ($niches === [])
                                    from your admin's list (none yet)
                                @else
                                    one of: {{ implode(', ', $niches) }}
                                @endif
                            </td></tr>
                            <tr><td class="fw-semibold text-nowrap">Email 1, 2, 3…</td><td>one email per column, or several in one cell separated by commas</td></tr>
                            <tr><td class="fw-semibold text-nowrap">Status</td><td>Hot / Warm / Cold (empty = Cold)</td></tr>
                            <tr><td class="fw-semibold text-nowrap">Notes</td><td>free text</td></tr>
                            <tr><td class="fw-semibold text-nowrap text-body-secondary">Also</td><td class="text-body-secondary">Contact name, Performance (PageSpeed 0–100)</td></tr>
                            <tr><td class="fw-semibold text-nowrap">Anything else</td><td>kept as your own field (e.g. Payment, Turnaround), or left out: you choose</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ \App\Support\Asset::url('js/contacts.js') }}"></script>
@endpush
