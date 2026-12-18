<?php

namespace Tests\Feature\Marketing;

use App\Models\Contact;
use App\Models\ContactImport;
use App\Models\Niche;
use App\Models\User;
use App\Services\Marketing\ContactImporter;
use App\Services\Marketing\ContactSheetAnalyzer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\ConfirmsContactImports;
use Tests\TestCase;

/** Any file is read, its columns worked out, checked by the user, then imported. Plus own fields. */
class ContactImportReviewTest extends TestCase
{
    use ConfirmsContactImports;
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Niche::create(['name' => 'News']);
    }

    /** @return list<array{header: string, field: string, name: string, how: string}> */
    private function columns(array $sheet): array
    {
        return $sheet['columns'];
    }

    public function test_columns_are_worked_out_from_their_names_and_values(): void
    {
        $analyzer = app(ContactSheetAnalyzer::class);

        // Own column names, a title above them, an unknown column.
        $sheet = $analyzer->analyze([
            ['My outreach list'],
            ['Site', 'Domain Authority (DA)', 'Ahrefs DR', 'Guest Post Price ($)', 'Contact Email', 'Organic Traffic', 'Payment'],
            ['techtoday.com', '45', '50', '$120', 'editor@techtoday.com', '25k', 'PayPal'],
        ]);
        $this->assertNull($sheet['error']);
        $this->assertSame(['website', 'da', 'dr', 'price', 'emails', 'traffic', 'extra'], array_column($sheet['columns'], 'field'));
        $this->assertSame('Payment', $sheet['columns'][6]['name']);
        $this->assertSame([['techtoday.com', '45', '50', '$120', 'editor@techtoday.com', '25k', 'PayPal']], $sheet['rows']);

        // No column names at all: guessed from the values.
        $sheet = $analyzer->analyze([
            ['techtoday.com', 'editor@techtoday.com', '45', '50', '12000', 'Dofollow', '$90', 'News'],
            ['daily.pk', 'x@daily.pk', '30', '33', '5000', 'nofollow', '$50', 'news'],
        ]);
        $this->assertFalse($sheet['has_header']);
        $this->assertSame(['website', 'emails', 'da', 'dr', 'traffic', 'link_type', 'price', 'niche'], array_column($sheet['columns'], 'field'));

        // Only emails: the website comes from the address, not from Gmail.
        $sheet = $analyzer->analyze([['Name', 'Email'], ['Ali', 'ali@hunario.com'], ['Sara', 'sara@gmail.com']]);
        $this->assertSame(['contact_name', 'emails', 'website'], array_column($sheet['columns'], 'field'));
        $this->assertSame(['hunario.com', ''], array_column($sheet['rows'], 2));

        // Plain text, e.g. copied from an email.
        $text = "Hi, here are my sites\ntechtoday.com - editor@techtoday.com DA 45 DR 50 price \$120\nContact sara@newsportal.pk for guest posts, 80 USD\nthanks";
        $sheet = $analyzer->analyze(app(ContactImporter::class)->textRows($text));
        $this->assertSame('lines', $sheet['kind']);
        $this->assertSame(['website', 'emails', 'da', 'dr', 'price', 'skip'], array_column($sheet['columns'], 'field'));
        $this->assertSame(['techtoday.com', 'editor@techtoday.com', '45', '50', '120'], array_slice($sheet['rows'][0], 0, 5));
        $this->assertSame(['newsportal.pk', 'sara@newsportal.pk', '', '', '80'], array_slice($sheet['rows'][1], 0, 5));
        $this->assertCount(2, $sheet['rows']);

        $this->assertSame('No contacts found: the file is empty.', $analyzer->analyze([[''], []])['error']);
    }

    public function test_user_fixes_columns_and_cells_then_imports(): void
    {
        $csv = "Website,Moz,Payment,Email\ngood.com,30,PayPal,a@good.com\nbad site,20,Wise,b@x.com\n";

        $this->actingAs($this->user)
            ->post(route('marketing.contacts.import.store'), ['file' => UploadedFile::fake()->createWithContent('list.csv', $csv)])
            ->assertRedirect(route('marketing.contacts.import.review'));

        $this->get(route('marketing.contacts.import.review'))->assertOk()
            ->assertSee('list.csv')->assertSee('not a known column: kept as your own field')
            ->assertSee('No web link: skipped');
        $this->assertSame(0, Contact::count());

        // "Moz" is DA here; the broken website is fixed in its cell; "Check again" first.
        $columns = [
            ['field' => 'website', 'name' => ''],
            ['field' => 'da', 'name' => ''],
            ['field' => 'extra', 'name' => 'Pays by'],
            ['field' => 'emails', 'name' => ''],
        ];
        $rows = [['good.com', '30', 'PayPal', 'a@good.com'], ['fixed.com', '20', 'Wise', 'b@fixed.com']];

        $this->put(route('marketing.contacts.import.update'), ['columns' => $columns, 'rows_json' => json_encode($rows), 'action' => 'check'])
            ->assertRedirect(route('marketing.contacts.import.review'))
            ->assertSessionHas('success');
        $this->assertSame(0, Contact::count());
        $this->get(route('marketing.contacts.import.review'))->assertSee('fixed.com')->assertDontSee('No web link: skipped');

        $this->confirmImport()
            ->assertRedirect(route('marketing.contacts.import'))
            ->assertSessionHas('success', 'Import finished: 2 added.');

        $fixed = $this->user->contacts()->where('domain', 'fixed.com')->sole();
        $this->assertSame(20, $fixed->da);
        $this->assertSame(['b@fixed.com'], $fixed->emails);
        $this->assertSame(['Pays by' => 'Wise'], $fixed->extra);
        $this->assertSame(0, ContactImport::count());

        // Updating keeps own fields that the file does not have.
        $fixed->update(['extra' => ['Pays by' => 'Wise', 'Turnaround' => '3 days']]);
        $this->post(route('marketing.contacts.import.store'), ['rows' => "website,payment\nfixed.com,Payoneer", 'update_existing' => '1']);
        $this->confirmImport(['columns' => [['field' => 'website', 'name' => ''], ['field' => 'extra', 'name' => 'Pays by']]])
            ->assertSessionHas('success', 'Import finished: 1 updated.');
        $this->assertSame(['Pays by' => 'Payoneer', 'Turnaround' => '3 days'], $fixed->fresh()->extra);
    }

    public function test_wrong_column_choices_are_refused_and_edits_kept(): void
    {
        $this->actingAs($this->user)->post(route('marketing.contacts.import.store'), ['rows' => "website,DA,DR\none.com,10,20"]);

        $put = fn (array $columns, string $action = 'import') => $this->put(route('marketing.contacts.import.update'), [
            'columns' => $columns, 'action' => $action, 'rows_json' => json_encode([['two.com', '11', '21']]),
        ]);

        $put([['field' => 'skip', 'name' => ''], ['field' => 'da', 'name' => ''], ['field' => 'dr', 'name' => '']])
            ->assertSessionHasErrors(['columns' => 'Choose the column that holds the web link: it is needed for every contact.']);
        $put([['field' => 'website', 'name' => ''], ['field' => 'da', 'name' => ''], ['field' => 'da', 'name' => '']])
            ->assertSessionHasErrors(['columns' => '"DA" is chosen for 2 columns. Choose it for one column only.']);
        $put([['field' => 'website', 'name' => ''], ['field' => 'extra', 'name' => 'Score'], ['field' => 'extra', 'name' => 'score']])
            ->assertSessionHasErrors('columns');
        $put([['field' => 'website', 'name' => ''], ['field' => 'nonsense', 'name' => '']])->assertSessionHasErrors('columns');

        $this->assertSame(0, Contact::count());
        $this->assertSame([['two.com', '11', '21']], ContactImport::sole()->rows); // the edit was kept

        $this->put(route('marketing.contacts.import.update'), [
            'columns' => [['field' => 'website', 'name' => ''], ['field' => 'da', 'name' => ''], ['field' => 'dr', 'name' => '']],
            'action' => 'import', 'rows_json' => '{"not": "rows"}',
        ])->assertSessionHasErrors('columns');
    }

    public function test_each_user_sees_only_their_own_file_and_can_discard_it(): void
    {
        $this->actingAs($this->user)->post(route('marketing.contacts.import.store'), ['rows' => "website\nmine.com"]);

        $other = User::factory()->create();
        $this->actingAs($other)->get(route('marketing.contacts.import.review'))
            ->assertRedirect(route('marketing.contacts.import'))->assertSessionHas('error', 'Nothing to review: upload a file first.');
        $this->put(route('marketing.contacts.import.update'), ['columns' => [['field' => 'website']], 'action' => 'import'])
            ->assertRedirect(route('marketing.contacts.import'));
        $this->delete(route('marketing.contacts.import.discard'));
        $this->assertSame(1, ContactImport::count());

        $this->actingAs($this->user)->get(route('marketing.contacts.import'))->assertSee('A file is waiting for you to check it');
        $this->delete(route('marketing.contacts.import.discard'))->assertSessionHas('success', 'The file was put aside. Nothing was imported.');
        $this->assertSame(0, ContactImport::count());
        $this->assertSame(0, Contact::count());

        $this->post(route('marketing.contacts.import.store'), ['rows' => "website\none.com"]);
        $this->post(route('marketing.contacts.import.store'), ['rows' => "website\ntwo.com"]);
        $this->assertSame([['two.com']], ContactImport::sole()->rows); // a new upload replaces the old

        auth()->logout();
        $this->get(route('marketing.contacts.import.review'))->assertRedirect(route('login'));
    }

    public function test_own_fields_on_the_contact_form(): void
    {
        $this->actingAs($this->user)->get(route('marketing.contacts.create'))->assertOk()->assertSee('Add field');

        $this->post(route('marketing.contacts.store'), [
            'website' => 'mysite.com', 'status' => 'cold',
            'extra_names' => ['Payment', 'Turnaround', ''], 'extra_values' => ['PayPal', '3 days', ''],
        ])->assertRedirect();
        $contact = $this->user->contacts()->sole();
        $this->assertSame(['Payment' => 'PayPal', 'Turnaround' => '3 days'], $contact->extra);

        $this->get(route('marketing.contacts.edit', $contact->id))->assertSee('Turnaround')->assertSee('3 days');
        $this->get(route('marketing.contacts.index', ['search' => 'PayPal']))->assertSee('mysite.com');

        $this->put(route('marketing.contacts.update', $contact->id), [
            'website' => 'mysite.com', 'status' => 'cold', 'extra_names' => ['', 'Payment', 'payment'], 'extra_values' => ['x', 'a', 'b'],
        ])->assertSessionHasErrors('extra');
        $this->put(route('marketing.contacts.update', $contact->id), [
            'website' => 'mysite.com', 'status' => 'cold', 'extra_names' => [str_repeat('n', 41)], 'extra_values' => ['x'],
        ])->assertSessionHasErrors('extra_names.0');

        $this->put(route('marketing.contacts.update', $contact->id), ['website' => 'mysite.com', 'status' => 'cold'])->assertRedirect();
        $this->assertNull($contact->fresh()->extra);
    }
}
