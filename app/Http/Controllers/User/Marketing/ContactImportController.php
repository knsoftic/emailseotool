<?php

namespace App\Http\Controllers\User\Marketing;

use App\Http\Controllers\Controller;
use App\Services\Marketing\ContactImporter;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Email marketing: many contacts at once, from a CSV file or rows pasted from
 * Excel / Google Sheets.
 */
class ContactImportController extends Controller
{
    private const MAX_FILE_KB = 2048;

    public function create(): View
    {
        return view('user.marketing.contacts.import', [
            'maxRows' => ContactImporter::MAX_ROWS,
            'maxFileKb' => self::MAX_FILE_KB,
        ]);
    }

    public function store(Request $request, ContactImporter $importer): RedirectResponse
    {
        $request->validate([
            'file' => ['nullable', 'file', 'max:'.self::MAX_FILE_KB, 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel,text/tab-separated-values'],
            'rows' => ['nullable', 'string', 'max:1000000'],
        ], [
            'file.max' => 'The file is larger than 2 MB. Split it into smaller files.',
            'file.mimetypes' => 'Upload a CSV file. In Excel: File → Save As → "CSV UTF-8". Or copy the rows and paste them below.',
        ]);

        $text = $request->hasFile('file')
            ? (string) file_get_contents($request->file('file')->getRealPath())
            : (string) $request->input('rows', '');

        if (trim($text) === '') {
            throw ValidationException::withMessages(['file' => 'Choose a CSV file or paste your rows.']);
        }

        $result = $importer->import($request->user(), $text, $request->boolean('update_existing'));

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

    /** An example file with every column the import understands. */
    public function sample(): Response
    {
        $rows = [
            ['website', 'email', 'name', 'category', 'niche', 'DA', 'DR', 'SS', 'performance', 'traffic', 'price', 'link type', 'status', 'notes'],
            ['https://example-tech-blog.com', 'editor@example-tech-blog.com', 'Sara Khan', 'Technology', 'SEO', '45', '52', '3', '88', '25000', '120', 'dofollow', 'hot', 'Replies within a day'],
            ['example-food.com', 'info@example-food.com; ads@example-food.com', 'Ali Raza', 'Food', 'Recipes', '30', '28', '8', '64', '8000', '60', 'nofollow', 'cold', ''],
        ];

        $csv = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($csv, $row, ',', '"', '');
        }
        rewind($csv);
        $content = "\xEF\xBB\xBF".stream_get_contents($csv); // Excel opens it as UTF-8
        fclose($csv);

        return response($content, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="contacts-sample.csv"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
