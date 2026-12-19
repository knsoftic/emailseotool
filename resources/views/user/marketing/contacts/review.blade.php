@extends('layouts.user')

@section('title', 'Check the import')

@php
    $states = [
        'new' => ['New', 'success', 'bi-plus-circle'],
        'update' => ['Updates saved contact', 'primary', 'bi-arrow-repeat'],
        'exists' => ['Already saved: skipped', 'secondary', 'bi-check2'],
        'invalid' => ['No web link: skipped', 'danger', 'bi-x-octagon'],
        'duplicate' => ['Twice in file: skipped', 'warning', 'bi-files'],
        'sample' => ['Example row: skipped', 'secondary', 'bi-eye-slash'],
        'empty' => ['Empty row', 'secondary', 'bi-dash'],
    ];
    $adding = ($counts['new'] ?? 0) + ($counts['update'] ?? 0);
    $problemCount = collect($outcomes)->filter(fn ($o) => in_array($o['state'], ['invalid', 'duplicate'], true) || $o['notes'] !== [])->count();
    $skipCount = ($counts['exists'] ?? 0) + ($counts['sample'] ?? 0) + ($counts['invalid'] ?? 0) + ($counts['duplicate'] ?? 0);
    $howText = ['name' => 'from the column name', 'values' => 'guessed from the values', 'email' => 'taken from the emails', 'text' => 'picked out of the text'];
@endphp

@section('content')
    <div class="page-header">
        <div class="min-w-0">
            <h1>Check before importing</h1>
            <p class="text-break">
                <strong>{{ $import->filename ?? 'Pasted rows' }}</strong>:
                {{ number_format(count($rows)) }} {{ \Illuminate\Support\Str::plural('row', count($rows)) }}, {{ count($columns) }} {{ \Illuminate\Support\Str::plural('column', count($columns)) }}.
                The system worked out what each column is. Change a column at the top if it guessed wrong, click any cell to fix it, then press Import.
            </p>
        </div>
        <div class="d-flex gap-2">
            <form method="POST" action="{{ route('marketing.contacts.import.discard') }}" data-confirm="Put this file aside? Nothing will be imported.">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-x-lg me-1"></i> Discard</button>
            </form>
        </div>
    </div>

    @if ($notes !== [])
        <div class="card mb-3">
            <div class="card-body py-3">
                <div class="fw-semibold mb-1"><i class="bi bi-magic me-1"></i> How the file was read</div>
                <ul class="small mb-0 ps-3">
                    @foreach ($notes as $note)
                        <li>{{ $note }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    @error('columns')
        <div class="alert alert-danger d-flex gap-2" role="alert"><i class="bi bi-exclamation-triangle-fill"></i><div>{{ $message }}</div></div>
    @enderror
    @if (! $hasWebsite)
        <div class="alert alert-warning d-flex gap-2" role="alert">
            <i class="bi bi-signpost-split"></i>
            <div>No column is set as <strong>Web Link</strong>. Choose it above the column that holds the websites, then press Check again.</div>
        </div>
    @endif

    @php
        $room = auth()->user()->contactRoom();
    @endphp
    @if ($room !== null && ($counts['new'] ?? 0) > $room)
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle me-1"></i>
            Your plan allows {{ number_format(auth()->user()->contact_limit) }} contacts, so only {{ number_format($room) }} more can be added.
            The first {{ number_format($room) }} new {{ \Illuminate\Support\Str::plural('row', $room) }} will be added; the other {{ number_format(($counts['new'] ?? 0) - $room) }} will be skipped.
        </div>
    @endif

    <div class="row g-3 mb-3">
        @foreach ([
            ['To add', $counts['new'] ?? 0, 'New contacts', 'bi-plus-circle', 'success'],
            ['To update', $counts['update'] ?? 0, 'Already saved, will be updated', 'bi-arrow-repeat', 'primary'],
            ['Skipped', $skipCount, 'Already saved, examples, twice or no link', 'bi-skip-forward', 'secondary'],
            ['To check', $problemCount, 'Rows with a note or problem', 'bi-exclamation-circle', 'warning'],
        ] as [$label, $value, $hint, $icon, $color])
            <div class="col-6 col-lg-3">
                <div class="card h-100">
                    <div class="card-body py-3 d-flex gap-3 align-items-center">
                        <span class="stat-icon text-{{ $color }}"><i class="bi {{ $icon }} fs-4"></i></span>
                        <div class="min-w-0">
                            <div class="review-count">{{ number_format($value) }}</div>
                            <div class="small fw-semibold">{{ $label }}</div>
                            <div class="small text-body-secondary text-truncate">{{ $hint }}</div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <form method="POST" action="{{ route('marketing.contacts.import.update') }}" data-review-form>
        @csrf
        @method('PUT')
        <input type="hidden" name="rows_json" value="" data-rows-json>
        <input type="hidden" name="action" value="check" data-action>

        <div class="card">
            <div class="card-body p-3 d-flex flex-wrap align-items-center gap-2 border-bottom">
                <ul class="nav nav-pills flex-wrap gap-1 me-auto" role="tablist" aria-label="Show rows">
                    @foreach (['all' => ['All', count($rows)], 'adding' => ['To add', $adding], 'problems' => ['To check', $problemCount], 'skipped' => ['Skipped', $skipCount]] as $key => [$label, $count])
                        <li class="nav-item">
                            <button type="button" @class(['nav-link py-1 px-3', 'active' => $key === 'all']) data-row-filter="{{ $key }}">
                                {{ $label }} <span class="badge text-bg-light ms-1">{{ number_format($count) }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
                <div class="form-check mb-0 me-2">
                    <input class="form-check-input" type="checkbox" name="update_existing" value="1" id="update_existing" @checked($update) data-review-change>
                    <label class="form-check-label small" for="update_existing" title="Off: a website you already have is skipped. On: its filled-in cells replace the saved values and new emails are added.">Update contacts that already exist</label>
                </div>
                <button type="submit" class="btn btn-outline-secondary" data-submit-action="check">
                    <i class="bi bi-arrow-clockwise me-1"></i> Check again
                </button>
                <button type="submit" class="btn btn-primary" data-submit-action="import" @disabled(! $hasWebsite)>
                    <i class="bi bi-upload me-1"></i> Import <span data-import-count>{{ number_format($adding) }}</span> {{ \Illuminate\Support\Str::plural('contact', $adding) }}
                </button>
            </div>

            <div class="alert alert-info rounded-0 border-0 border-bottom small mb-0 py-2 d-none" data-dirty-note>
                <i class="bi bi-pencil me-1"></i> You changed the file. Press <strong>Check again</strong> to see the result, or <strong>Import</strong> to save it as it is now.
            </div>

            <div class="review-scroll">
                <table class="table table-sm table-bordered align-top mb-0 review-table">
                    <thead>
                        <tr>
                            <th class="text-body-secondary small" scope="col">#</th>
                            <th class="small" scope="col" style="min-width: 170px;">Result</th>
                            @foreach ($columns as $i => $column)
                                <th scope="col" class="review-column">
                                    <div class="small text-body-secondary text-truncate mb-1" title="{{ $column['header'] }}">{{ $column['header'] }}</div>
                                    <select name="columns[{{ $i }}][field]" class="form-select form-select-sm" aria-label="Save column {{ $column['header'] }} as" data-column-field data-review-change>
                                        @foreach ($fields as $value => $label)
                                            <option value="{{ $value }}" @selected($column['field'] === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <input type="text" name="columns[{{ $i }}][name]" value="{{ $column['name'] ?: $column['header'] }}" maxlength="40"
                                           @class(['form-control form-control-sm mt-1', 'd-none' => $column['field'] !== 'extra'])
                                           placeholder="Field name" aria-label="Own field name for {{ $column['header'] }}" data-column-name data-review-change>
                                    @if (($column['how'] ?? '') !== '' && isset($howText[$column['how']]))
                                        <div class="review-how">{{ $howText[$column['how']] }}</div>
                                    @elseif ($column['field'] === 'extra')
                                        <div class="review-how">not a known column: kept as your own field</div>
                                    @endif
                                </th>
                            @endforeach
                            <th scope="col"><span class="visually-hidden">Remove</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $r => $cells)
                            @php
                                $outcome = $outcomes[$r] ?? null;
                                $state = $outcome['state'] ?? 'unknown';
                                [$label, $color, $icon] = $states[$state] ?? ['Not checked', 'secondary', 'bi-question-circle'];
                                $group = match ($state) { 'new', 'update' => 'adding', 'unknown' => 'unknown', default => 'skipped' };
                                $problem = in_array($state, ['invalid', 'duplicate'], true) || ($outcome['notes'] ?? []) !== [];
                            @endphp
                            <tr data-row data-group="{{ $group }}" @if ($problem) data-problem @endif>
                                <td class="text-body-secondary small">{{ $r + $firstLine }}</td>
                                <td class="small">
                                    <span class="badge text-bg-{{ $color }} {{ $color === 'warning' ? 'text-dark' : '' }}"><i class="bi {{ $icon }} me-1"></i>{{ $label }}</span>
                                    @if ($state === 'duplicate' && isset($outcome['first']))
                                        <div class="text-body-secondary mt-1">Same site as row {{ $outcome['first'] }}</div>
                                    @endif
                                    @foreach ($outcome['notes'] ?? [] as $note)
                                        <div class="text-warning-emphasis mt-1">{{ ucfirst($note) }}</div>
                                    @endforeach
                                </td>
                                @foreach ($columns as $i => $column)
                                    <td class="review-cell" contenteditable="true" spellcheck="false" data-cell>{{ $cells[$i] ?? '' }}</td>
                                @endforeach
                                <td>
                                    <button type="button" class="btn btn-sm btn-link text-body-secondary p-0" data-remove-row title="Remove this row" aria-label="Remove row {{ $r + $firstLine }}">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-body py-2 small text-body-secondary border-top d-none" data-filter-empty>No rows here.</div>
        </div>
    </form>
@endsection

@push('scripts')
    <script src="{{ \App\Support\Asset::url('js/contact-review.js') }}"></script>
@endpush
