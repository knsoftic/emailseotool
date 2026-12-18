@extends('layouts.user')

@section('title', 'Import contacts')

@section('content')
    <div class="page-header">
        <div>
            <h1>Import contacts</h1>
            <p>Add many websites at once: fill in the sample sheet and upload it, or copy rows from Excel / Google Sheets and paste them.</p>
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

    <div class="card mb-3 import-steps">
        <div class="card-body p-4">
            <div class="row g-3 align-items-center">
                <div class="col-lg-8">
                    <ol class="import-steps-list mb-0">
                        <li><strong>Download the sample sheet.</strong> It has every column, three example rows and drop-down lists for Type, Niche, Dofollow and Status.</li>
                        <li><strong>Fill in your websites,</strong> one per row. Write over the example rows; any left are skipped.</li>
                        <li><strong>Upload the sheet below</strong> and press Import. No need to save it as CSV.</li>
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

                        <label for="file" class="form-label fw-semibold">Excel sheet or CSV file</label>
                        <input id="file" type="file" name="file" accept=".xlsx,.csv,.txt,.tsv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv,text/plain"
                               @class(['form-control', 'is-invalid' => $errors->has('file')])>
                        @error('file')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @else
                            <div class="form-text">Excel (.xlsx) or CSV, up to {{ $maxFileKb / 1024 }} MB and {{ number_format($maxRows) }} rows.</div>
                        @enderror

                        <div class="d-flex align-items-center gap-2 my-3 text-body-secondary small">
                            <hr class="flex-grow-1 my-0"> or paste <hr class="flex-grow-1 my-0">
                        </div>

                        <label for="rows" class="form-label fw-semibold">Rows from Excel or Google Sheets</label>
                        <textarea id="rows" name="rows" rows="8" spellcheck="false" class="form-control font-monospace small"
                                  placeholder="Web Name&#9;Web Link&#9;DA&#9;Price&#9;Email 1&#10;Tech Today&#9;techtoday.com&#9;45&#9;120&#9;editor@techtoday.com">{{ old('rows') }}</textarea>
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
                    <p class="small text-body-secondary">The first row holds the column names. Their order does not matter and other columns are ignored. Only <strong>Web Link</strong> is required.</p>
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
