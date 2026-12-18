<?php

namespace App\Http\Controllers\User\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Niche;
use App\Services\Marketing\ContactImporter;
use App\Services\Marketing\ContactSample;
use App\Support\Activity;
use App\Support\Xlsx\XlsxException;
use App\Support\Xlsx\XlsxReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Email marketing: many contacts at once, from the Excel sample sheet, a CSV
 * file or rows pasted from Excel / Google Sheets.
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

    public function create(): View
    {
        return view('user.marketing.contacts.import', [
            'maxRows' => ContactImporter::MAX_ROWS,
            'maxFileKb' => self::MAX_FILE_KB,
            'niches' => Niche::names(),
        ]);
    }

    public function store(Request $request, ContactImporter $importer): RedirectResponse
    {
        $request->validate([
            'file' => ['nullable', 'file', 'max:'.self::MAX_FILE_KB, 'extensions:xlsx,csv,txt,tsv', 'mimetypes:'.implode(',', self::MIME_TYPES)],
            'rows' => ['nullable', 'string', 'max:1000000'],
        ], [
            'file.max' => 'The file is larger than 2 MB. Split it into smaller files.',
            'file.extensions' => 'Upload the Excel sheet (.xlsx) or a CSV file. An old .xls file: open it in Excel and save it as "Excel Workbook (.xlsx)".',
            'file.mimetypes' => 'Upload the Excel sheet (.xlsx) or a CSV file. Or copy the rows and paste them below.',
        ]);

        $file = $request->file('file');
        $update = $request->boolean('update_existing');

        if ($file !== null && strtolower($file->getClientOriginalExtension()) === 'xlsx') {
            try {
                $rows = $this->reader->rows($file->getRealPath(), ContactImporter::MAX_ROWS + 1);
            } catch (XlsxException $e) {
                throw ValidationException::withMessages(['file' => $e->getMessage()]);
            }
            $result = $importer->importRows($request->user(), $rows, $update);
        } else {
            $text = $file !== null
                ? (string) file_get_contents($file->getRealPath())
                : (string) $request->input('rows', '');

            if (trim($text) === '') {
                throw ValidationException::withMessages(['file' => 'Choose the Excel sheet or a CSV file, or paste your rows.']);
            }

            $result = $importer->import($request->user(), $text, $update);
        }

        if ($result['error'] !== null) {
            return back()->withInput($request->except('file'))->with('error', $result['error']);
        }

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
