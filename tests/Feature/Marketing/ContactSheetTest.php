<?php

namespace Tests\Feature\Marketing;

use App\Models\Contact;
use App\Models\Niche;
use App\Models\User;
use App\Services\Marketing\ContactSample;
use App\Support\Xlsx\XlsxReader;
use App\Support\Xlsx\XlsxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\ConfirmsContactImports;
use Tests\TestCase;
use ZipArchive;

/** The Excel sample sheet: download, fill in, upload. */
class ContactSheetTest extends TestCase
{
    use ConfirmsContactImports;
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        foreach (['News', 'General', 'Entertainment'] as $name) {
            Niche::create(['name' => $name]);
        }
    }

    private function upload(string $content, string $name = 'contacts.xlsx'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function read(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($path, $content);

        try {
            return (new XlsxReader)->rows($path, 100);
        } finally {
            unlink($path);
        }
    }

    public function test_sample_sheet_downloads_with_columns_examples_and_lists(): void
    {
        $response = $this->actingAs($this->user)->get(route('marketing.contacts.sample'))->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('Content-Disposition', 'attachment; filename="contacts-sample-sheet.xlsx"');

        $rows = $this->read($response->getContent());
        $this->assertSame(ContactSample::HEADERS, $rows[0]);
        $this->assertCount(4, $rows);
        $this->assertSame(['Tech Today', 'https://tech-today.example.com', 'Guest post', '45', '52', '3', '120', '25000', 'Dofollow', 'Entertainment'], array_slice($rows[1], 0, 10));

        $path = tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($path, $response->getContent());
        $zip = new ZipArchive;
        $zip->open($path);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $lists = $zip->getFromName('xl/worksheets/sheet3.xml');
        $zip->close();
        unlink($path);

        $this->assertStringContainsString('<formula1>"Guest post,Link insertion,Both"</formula1>', $sheet);
        $this->assertStringContainsString('<formula1>Lists!$A$2:$A$4</formula1>', $sheet); // the admin's niches
        $this->assertStringContainsString('state="frozen"', $sheet);
        $this->assertStringContainsString('Entertainment', $lists);

        $this->get(route('marketing.contacts.import'))->assertOk()
            ->assertSee('Download sample sheet')
            ->assertSee('one of: Entertainment, General, News');
    }

    public function test_filled_in_sheet_imports_every_column_and_email(): void
    {
        $sheet = (new XlsxWriter)->sheet('Contacts', [
            ContactSample::HEADERS,
            ['Tech Today', 'https://tech-today.example.com', 'Guest post', 45, 52, 3, 120, 25000, 'Dofollow', 'News', 'a@x.com', '', '', 'Hot', ''], // example row
            ['Daily Buzz', 'https://www.DailyBuzz.com/write', 'LI', 40, 38, 2, '$90', '12k', 'DF', 'news', 'Editor@dailybuzz.com', 'ads@dailybuzz.com', 'bad-email', 'warm', 'Wants a draft first'],
            ['', 'fun-world.net', 'GP + LI', 25.0, '', 7, '', 3000, 'Nofollow', 'Cooking', 'hi@fun-world.net', '', '', '', ''],
            ['Odd', 'odd-site.org', 'Banner ad', 101, '', '', 'ask', '', '', '', '', '', '', '', ''],
        ])->build();

        $this->actingAs($this->user)
            ->post(route('marketing.contacts.import.store'), ['file' => $this->upload($sheet)])
            ->assertRedirect(route('marketing.contacts.import.review'));
        $this->confirmImport()
            ->assertRedirect(route('marketing.contacts.import'))
            ->assertSessionHas('success', 'Import finished: 3 added, 1 skipped.');

        $buzz = $this->user->contacts()->where('domain', 'dailybuzz.com')->sole();
        $this->assertSame(['Daily Buzz', 'link_insertion', 'News', 'dofollow', 'warm'], [$buzz->site_name, $buzz->post_type, $buzz->niche, $buzz->link_type, $buzz->status]);
        $this->assertSame(['editor@dailybuzz.com', 'ads@dailybuzz.com'], $buzz->emails);
        $this->assertSame([40, 38, 2, 12000, '90.00'], [$buzz->da, $buzz->dr, $buzz->spam_score, $buzz->traffic, $buzz->price]);
        $this->assertSame('Wants a draft first', $buzz->notes);

        $fun = $this->user->contacts()->where('domain', 'fun-world.net')->sole();
        $this->assertSame([null, 'both', null, 25, 'cold', null], [$fun->site_name, $fun->post_type, $fun->niche, $fun->da, $fun->status, $fun->price]);

        $odd = $this->user->contacts()->where('domain', 'odd-site.org')->sole();
        $this->assertNull($odd->post_type);

        $messages = session('import_messages');
        $this->assertContains('Row 3 (dailybuzz.com): "bad-email" is not a valid email, left out.', $messages);
        $this->assertContains('Row 4 (fun-world.net): niche "Cooking" is not in the niche list, left empty.', $messages);
        $this->assertContains('Row 5 (odd-site.org): DA "101" is not a number from 0 to 100, left empty.', $messages);
        $this->assertContains('Row 5 (odd-site.org): price "ask" is not a number, left empty.', $messages);
        $this->assertContains('Row 5 (odd-site.org): type "Banner ad" is not Guest post, Link insertion or Both, left empty.', $messages);
        $this->assertContains('1 example row from the sample sheet (example.com) skipped: put your own websites in their place.', $messages);
        $this->assertSame(0, Contact::where('domain', 'tech-today.example.com')->count());
    }

    public function test_sheet_saved_by_excel_is_read_with_shared_strings_and_gaps(): void
    {
        // How Excel itself saves: shared strings, rich text, numbers as floats,
        // empty cells and rows left out, and the sheet behind a relationship.
        $strings = ['Web Link', 'Email 2', 'Notes', 'DA', 'first.com', 'b@first.com', 'third.com', 'c@third.com'];
        $si = implode('', array_map(fn ($s) => "<si><t>{$s}</t></si>", $strings))
            .'<si><r><t>Two </t></r><r><rPr><b/></rPr><t>parts</t></r><rPh><t>skip</t></rPh></si>';
        $sheet = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="C1" t="s"><v>1</v></c><c r="D1" t="s"><v>2</v></c><c r="E1" t="s"><v>3</v></c></row>'
            .'<row r="2"><c r="A2" t="s"><v>4</v></c><c r="C2" t="s"><v>5</v></c><c r="D2" t="s"><v>8</v></c><c r="E2"><v>45.000000000000007</v></c></row>'
            .'<row r="5"><c r="A5" t="s"><v>6</v></c><c r="C5" t="s"><v>7</v></c><c r="D5" t="str"><f>A5</f><v>formula text</v></c><c r="E5"><v>3.3E+1</v></c></row>'
            .'</sheetData></worksheet>';
        $content = $this->zip([
            'xl/workbook.xml' => '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Websites" sheetId="1" r:id="rId7"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId7" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="/xl/worksheets/data.xml"/><Relationship Id="rId8" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/></Relationships>',
            'xl/worksheets/data.xml' => $sheet,
            'xl/sharedStrings.xml' => '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.$si.'</sst>',
        ]);

        $rows = $this->read($content);
        $this->assertSame(['Web Link', '', 'Email 2', 'Notes', 'DA'], $rows[0]);
        $this->assertSame(['first.com', '', 'b@first.com', 'Two parts', '45'], $rows[1]);
        $this->assertSame([[], []], [$rows[2], $rows[3]]); // rows 3 and 4 were left out
        $this->assertSame(['third.com', '', 'c@third.com', 'formula text', '33'], $rows[4]);

        $this->actingAs($this->user)
            ->post(route('marketing.contacts.import.store'), ['file' => $this->upload($content)]);
        $this->confirmImport()->assertSessionHas('success', 'Import finished: 2 added.');
        $this->assertSame(['b@first.com'], $this->user->contacts()->where('domain', 'first.com')->sole()->emails);
        $this->assertSame(33, $this->user->contacts()->where('domain', 'third.com')->sole()->da);
    }

    public function test_bad_files_get_a_clear_message(): void
    {
        $this->actingAs($this->user);

        $this->post(route('marketing.contacts.import.store'), ['file' => $this->upload('just text, not a zip')])
            ->assertSessionHasErrors(['file' => 'This file is not an Excel workbook (.xlsx). In Excel: File → Save As → "Excel Workbook (.xlsx)", or upload a CSV file.']);

        $this->post(route('marketing.contacts.import.store'), ['file' => $this->upload("\xD0\xCF\x11\xE0 old excel", 'old.xls')])
            ->assertSessionHasErrors(['file' => 'Upload an Excel sheet (.xlsx), a CSV or a text file (.txt). An old .xls file: open it in Excel and save it as "Excel Workbook (.xlsx)".']);

        // A DOCTYPE could hide entity tricks: refused before parsing.
        $evil = $this->zip([
            'xl/workbook.xml' => '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "aaaa">]><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheets><sheet name="A" sheetId="1"/></sheets></workbook>',
        ]);
        $this->post(route('marketing.contacts.import.store'), ['file' => $this->upload($evil)])
            ->assertSessionHasErrors(['file' => 'This file could not be read safely. Save it again in Excel or upload a CSV file.']);

        $this->assertSame(0, Contact::count());
    }

    /**
     * @param  array<string, string>  $files
     */
    private function zip(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }
}
