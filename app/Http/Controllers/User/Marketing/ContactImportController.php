<?php

namespace App\Http\Controllers\User\Marketing;

use App\Http\Controllers\Controller;
use App\Models\ContactImport;
use App\Models\Niche;
use App\Services\Marketing\ContactImporter;
use App\Services\Marketing\ContactSample;
use App\Services\Marketing\ContactSheetAnalyzer;
use App\Support\Activity;
use App\Support\Xlsx\XlsxException;
use App\Support\Xlsx\XlsxReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Email marketing: many contacts at once, from any Excel sheet, CSV or text
 * file, or rows pasted from Excel / Google Sheets. The file is read and its
 * columns guessed; the user checks and edits it on the review page before
 * the contacts are saved.
 */
class ContactImportController extends Controller
{
    private const MAX_FILE_KB = 2048;

    /** What servers detect for .xlsx (a zip) and for CSV / text files. */
    private const MIME_TYPES = [
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream',
        'text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel', 'text/tab-separated-values',
    ];

    public function __construct(private readonly XlsxReader $reader) {}

    public function create(Request $request): View
    {
        return view('user.marketing.contacts.import', [
            'waiting' => $request->user()->contactImports()->latest('id')->first(),
            'maxRows' => ContactImporter::MAX_ROWS,
            'maxFileKb' => self::MAX_FILE_KB,
            'niches' => Niche::names(),
        ]);
    }

    /**
     * Reads the file (or pasted rows), works out its columns and puts it up for review.
     * Nothing is saved to the contacts yet.
     */
    public function store(Request $request, ContactSheetAnalyzer $analyzer, ContactImporter $importer): RedirectResponse
    {
        $request->validate([
            'file' => ['nullable', 'file', 'max:'.self::MAX_FILE_KB, 'extensions:xlsx,csv,txt,tsv', 'mimetypes:'.implode(',', self::MIME_TYPES)],
            'rows' => ['nullable', 'string', 'max:1000000'],
        ], [
            'file.max' => 'The file is larger than 2 MB. Split it into smaller files.',
            'file.extensions' => 'Upload an Excel sheet (.xlsx), a CSV or a text file (.txt). An old .xls file: open it in Excel and save it as "Excel Workbook (.xlsx)".',
            'file.mimetypes' => 'Upload an Excel sheet (.xlsx), a CSV or a text file. Or copy the rows and paste them below.',
        ]);

        $file = $request->file('file');

        if ($file !== null && strtolower($file->getClientOriginalExtension()) === 'xlsx') {
            try {
                $rows = $this->reader->rows($file->getRealPath(), ContactImporter::MAX_ROWS + 1);
            } catch (XlsxException $e) {
                throw ValidationException::withMessages(['file' => $e->getMessage()]);
            }
        } else {
            $text = $file !== null
                ? (string) file_get_contents($file->getRealPath())
                : (string) $request->input('rows', '');

            if (trim($text) === '') {
                throw ValidationException::withMessages(['file' => 'Choose a file (Excel, CSV or text), or paste your rows.']);
            }
            $rows = $importer->textRows($text);
        }

        $sheet = $analyzer->analyze($rows);
        if ($sheet['error'] !== null) {
            return back()->withInput($request->except('file'))->with('error', $sheet['error']);
        }

        // One review at a time: a new upload replaces the one not imported yet.
        $request->user()->contactImports()->delete();
        $request->user()->contactImports()->create([
            'filename' => $file !== null ? mb_substr($file->getClientOriginalName(), 0, 200) : null,
            'kind' => $sheet['kind'],
            'has_header' => $sheet['has_header'],
            'update_existing' => $request->boolean('update_existing'),
            'rows' => $sheet['rows'],
            'columns' => $sheet['columns'],
        ]);

        return redirect()->route('marketing.contacts.import.review')->with('review_notes', $sheet['notes']);
    }

    /** The file as read: what each column is saved as and what happens to each row. */
    public function review(Request $request, ContactImporter $importer): View|RedirectResponse
    {
        $import = $request->user()->contactImports()->latest('id')->first();
        if ($import === null) {
            return redirect()->route('marketing.contacts.import')->with('error', 'Nothing to review: upload a file first.');
        }

        $update = $import->update_existing;
        [$header, $extra] = $this->mapping($import->columns);
        $outcomes = $importer->review($request->user(), $header, $import->rows, $update, $extra, $this->firstLine($import));

        $counts = array_count_values(array_column($outcomes, 'state'));

        return view('user.marketing.contacts.review', [
            'import' => $import,
            'columns' => $import->columns,
            'rows' => $import->rows,
            'outcomes' => $outcomes,
            'firstLine' => $this->firstLine($import),
            'counts' => $counts,
            'update' => $update,
            'fields' => ContactSheetAnalyzer::FIELDS,
            'hasWebsite' => in_array('website', array_column($import->columns, 'field'), true),
            'notes' => session('review_notes', []),
        ]);
    }

    /** Saves the edits; then shows the review again ("check") or imports the contacts ("import"). */
    public function update(Request $request, ContactImporter $importer): RedirectResponse
    {
        $import = $request->user()->contactImports()->latest('id')->first();
        if ($import === null) {
            return redirect()->route('marketing.contacts.import')->with('error', 'Nothing to review: upload a file first.');
        }

        $width = count($import->columns);
        $request->validate([
            'columns' => ['required', 'array', 'size:'.$width],
            'columns.*.field' => ['required', Rule::in(array_keys(ContactSheetAnalyzer::FIELDS))],
            'columns.*.name' => ['nullable', 'string', 'max:40'],
            'rows_json' => ['nullable', 'string', 'max:10000000'],
            'action' => ['required', Rule::in(['check', 'import'])],
        ], [
            'columns.*.name.max' => 'A field name can be at most 40 characters.',
        ]);

        $columns = [];
        foreach ($import->columns as $i => $column) {
            $field = $request->input("columns.{$i}.field");
            $name = trim((string) $request->input("columns.{$i}.name", ''));
            $columns[] = ['field' => $field, 'name' => $field === 'extra' ? mb_substr($name !== '' ? $name : $column['header'], 0, 40) : ''] + $column;
        }

        $rows = $import->rows;
        if ($request->filled('rows_json')) {
            $rows = $this->editedRows((string) $request->input('rows_json'), $width);
        }

        $update = $request->boolean('update_existing');
        $import->update(['columns' => $columns, 'rows' => $rows, 'update_existing' => $update]);

        $problem = $this->mappingProblem($columns);
        if ($problem !== null) {
            return redirect()->route('marketing.contacts.import.review')->withErrors(['columns' => $problem]);
        }

        if ($request->input('action') === 'check') {
            return redirect()->route('marketing.contacts.import.review')
                ->with('success', 'Changes saved. Check the rows below, then press Import.');
        }

        [$header, $extra] = $this->mapping($columns);
        $result = $importer->importRows($request->user(), [$header, ...$rows], $update, $extra, $this->firstLine($import));

        if ($result['error'] !== null) {
            return redirect()->route('marketing.contacts.import.review')->with('error', $result['error']);
        }

        $import->delete();

        $summary = collect([
            $result['added'] ? "{$result['added']} added" : null,
            $result['updated'] ? "{$result['updated']} updated" : null,
            $result['skipped'] ? "{$result['skipped']} skipped" : null,
        ])->filter()->implode(', ');

        Activity::record($request->user(), 'contact.imported', 'Imported contacts: '.($summary ?: 'nothing to import'));

        return redirect()->route('marketing.contacts.import')
            ->with($result['added'] + $result['updated'] > 0 ? 'success' : 'error', 'Import finished: '.($summary ?: 'nothing to import').'.')
            ->with('import_messages', $result['messages']);
    }

    /** Row numbers as in the file: the header is row 1, when there is one. */
    private function firstLine(ContactImport $import): int
    {
        return $import->has_header ? 2 : 1;
    }

    /** Drops the file waiting for review; no contact is touched. */
    public function discard(Request $request): RedirectResponse
    {
        $request->user()->contactImports()->delete();

        return redirect()->route('marketing.contacts.import')->with('success', 'The file was put aside. Nothing was imported.');
    }

    /**
     * Column names the importer understands, and the columns saved as own fields.
     *
     * @param  list<array{field: string, name: string}>  $columns
     * @return array{0: list<string>, 1: array<int, string>}
     */
    private function mapping(array $columns): array
    {
        $header = [];
        $extra = [];
        foreach ($columns as $i => $column) {
            $header[] = ContactSheetAnalyzer::HEADERS[$column['field']] ?? '';
            if ($column['field'] === 'extra') {
                $extra[$i] = $column['name'];
            }
        }

        return [$header, $extra];
    }

    /** @param list<array{field: string, name: string, header: string}> $columns */
    private function mappingProblem(array $columns): ?string
    {
        $fields = array_count_values(array_column($columns, 'field'));
        if (! isset($fields['website'])) {
            return 'Choose the column that holds the web link: it is needed for every contact.';
        }
        foreach (ContactSheetAnalyzer::ONCE as $field) {
            if (($fields[$field] ?? 0) > 1) {
                return '"'.ContactSheetAnalyzer::FIELDS[$field].'" is chosen for '.$fields[$field].' columns. Choose it for one column only.';
            }
        }
        $names = [];
        foreach ($columns as $column) {
            if ($column['field'] !== 'extra') {
                continue;
            }
            $key = mb_strtolower($column['name']);
            if (isset($names[$key])) {
                return "Two columns are saved as the own field \"{$column['name']}\". Give them different names.";
            }
            $names[$key] = true;
        }

        return null;
    }

    /**
     * The rows as edited on the review page: a list of rows of text cells.
     *
     * @return list<list<string>>
     */
    private function editedRows(string $json, int $width): array
    {
        $rows = json_decode($json, true);
        if (! is_array($rows) || ! array_is_list($rows) || count($rows) > ContactImporter::MAX_ROWS) {
            throw ValidationException::withMessages(['columns' => 'The edited rows could not be read. Reload the page and try again.']);
        }

        $clean = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $cells = [];
            for ($i = 0; $i < $width; $i++) {
                $value = $row[$i] ?? '';
                $cells[] = is_scalar($value) ? mb_substr(trim((string) $value), 0, 2000) : '';
            }
            if (implode('', $cells) !== '') {
                $clean[] = $cells;
            }
        }

        return $clean;
    }

    /** The sample sheet: columns, example rows and drop-down lists, ready to fill in. */
    public function sample(ContactSample $sample): Response
    {
        return response($sample->xlsx(), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="contacts-sample-sheet.xlsx"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** The same sample as CSV, for Google Sheets or other programs. */
    public function sampleCsv(ContactSample $sample): Response
    {
        return response($sample->csv(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="contacts-sample.csv"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store',
        ]);
    }
}
