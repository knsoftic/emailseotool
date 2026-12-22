<?php

namespace Tests\Feature\Marketing;

use App\Models\Contact;
use App\Models\Niche;
use App\Models\User;
use App\Services\Marketing\ContactData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\ConfirmsContactImports;
use Tests\TestCase;

class ContactTest extends TestCase
{
    use ConfirmsContactImports;
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Niche::create(['name' => 'SEO']);
    }

    private function form(array $overrides = []): array
    {
        return array_merge([
            'website' => 'https://www.Example-Blog.com/write-for-us',
            'emails' => "Editor@Example-Blog.com, ads@example-blog.com\nads@example-blog.com",
            'site_name' => 'Example Blog',
            'contact_name' => 'Sara Khan',
            'niche' => 'seo',
            'post_type' => 'guest_post',
            'da' => 45,
            'dr' => 52,
            'spam_score' => 3,
            'performance' => 88,
            'traffic' => 25000,
            'price' => '120.50',
            'link_type' => 'dofollow',
            'status' => 'hot',
            'notes' => 'Replies fast',
        ], $overrides);
    }

    public function test_guests_are_sent_to_the_login(): void
    {
        $this->get(route('marketing.contacts.index'))->assertRedirect(route('login'));
        $this->post(route('marketing.contacts.store'), $this->form())->assertRedirect(route('login'));
        $this->assertDatabaseCount('contacts', 0);
    }

    public function test_user_adds_a_contact_with_several_emails(): void
    {
        $this->actingAs($this->user)
            ->post(route('marketing.contacts.store'), $this->form())
            ->assertRedirect(route('marketing.contacts.index'))
            ->assertSessionHas('success', 'example-blog.com added to your contacts.');

        $contact = Contact::sole();
        $this->assertSame($this->user->id, $contact->user_id);
        $this->assertSame('example-blog.com', $contact->domain);
        $this->assertSame('https://www.Example-Blog.com/write-for-us', $contact->website);
        $this->assertSame(['editor@example-blog.com', 'ads@example-blog.com'], $contact->emails);
        $this->assertSame('120.50', $contact->price);
        $this->assertSame('hot', $contact->status);
        $this->assertSame(['Example Blog', 'SEO', 'guest_post'], [$contact->site_name, $contact->niche, $contact->post_type]);

        $this->get(route('marketing.contacts.index'))->assertOk()
            ->assertSee('Example Blog')
            ->assertSee('Guest post')
            ->assertSee('example-blog.com')
            ->assertSee('editor@example-blog.com')
            ->assertSee('$120.5');
    }

    public function test_form_errors_are_clear(): void
    {
        $this->actingAs($this->user);
        Contact::factory()->for($this->user)->create(['domain' => 'taken.com', 'website' => 'https://taken.com']);

        $this->post(route('marketing.contacts.store'), $this->form(['website' => 'not a site']))
            ->assertSessionHasErrors(['website' => 'Enter a web address, for example example.com or https://example.com/blog.']);
        $this->post(route('marketing.contacts.store'), $this->form(['website' => 'javascript:alert(1)']))
            ->assertSessionHasErrors('website');
        $this->post(route('marketing.contacts.store'), $this->form(['website' => 'http://www.TAKEN.com/blog']))
            ->assertSessionHasErrors(['website' => 'You already have taken.com in your contacts.']);
        $this->post(route('marketing.contacts.store'), $this->form(['emails' => 'good@x.com, not-an-email']))
            ->assertSessionHasErrors(['emails' => 'Not a valid email: not-an-email.']);
        $this->post(route('marketing.contacts.store'), $this->form(['da' => 101, 'status' => 'boiling']))
            ->assertSessionHasErrors(['da', 'status']);

        $this->assertSame(1, Contact::count());
    }

    public function test_the_same_website_may_belong_to_two_users(): void
    {
        Contact::factory()->create(['domain' => 'example-blog.com']);

        $this->actingAs($this->user)->post(route('marketing.contacts.store'), $this->form())->assertSessionHasNoErrors();

        $this->assertSame(2, Contact::where('domain', 'example-blog.com')->count());
    }

    public function test_users_never_see_or_change_contacts_of_others(): void
    {
        $other = Contact::factory()->create(['domain' => 'secret-site.com']);

        $this->actingAs($this->user);
        $this->get(route('marketing.contacts.index'))->assertDontSee('secret-site.com');
        $this->get(route('marketing.contacts.index', ['search' => 'secret']))->assertDontSee('secret-site.com');
        $this->get(route('marketing.contacts.edit', $other->id))->assertNotFound();
        $this->put(route('marketing.contacts.update', $other->id), $this->form())->assertNotFound();
        $this->delete(route('marketing.contacts.destroy', $other->id))->assertNotFound();
        $this->post(route('marketing.contacts.bulk'), ['ids' => [$other->id], 'action' => 'delete'])->assertRedirect();

        $this->assertModelExists($other);
        $this->assertSame('cold', $other->fresh()->status);
    }

    public function test_user_edits_and_deletes_a_contact(): void
    {
        $contact = Contact::factory()->for($this->user)->create(['domain' => 'old.com', 'website' => 'https://old.com']);
        $back = route('marketing.contacts.index', ['status' => 'hot']);

        $this->actingAs($this->user)
            ->put(route('marketing.contacts.update', $contact->id), $this->form(['website' => 'old.com', 'price' => '', 'back' => $back]))
            ->assertRedirect($back);

        $contact->refresh();
        $this->assertSame('https://old.com', $contact->website);
        $this->assertNull($contact->price);
        $this->assertSame('hot', $contact->status);

        // A back link to another site is ignored.
        $this->delete(route('marketing.contacts.destroy', $contact->id), ['back' => 'https://evil.test/'])
            ->assertRedirect(route('marketing.contacts.index'));
        $this->assertModelMissing($contact);
    }

    public function test_filters_and_status_counts(): void
    {
        $make = fn (string $domain, array $values) => Contact::factory()->for($this->user)->create(['domain' => $domain, 'website' => "https://{$domain}"] + $values);
        $make('cheap-tech.com', ['post_type' => 'guest_post', 'niche' => 'SEO', 'price' => 40, 'da' => 20, 'status' => 'hot', 'link_type' => 'dofollow', 'spam_score' => 2]);
        $make('pricey-tech.com', ['post_type' => 'both', 'niche' => 'AI', 'price' => 300, 'da' => 70, 'status' => 'cold', 'link_type' => 'nofollow', 'spam_score' => 5]);
        $make('food-site.com', ['post_type' => 'link_insertion', 'niche' => 'Recipes', 'price' => 80, 'da' => 35, 'status' => 'warm', 'emails' => [], 'spam_score' => 40]);

        $this->actingAs($this->user);
        $see = fn (array $query) => $this->get(route('marketing.contacts.index', $query))->assertOk();

        $see(['post_type' => 'link_insertion'])->assertSee('food-site.com')->assertDontSee('cheap-tech.com')->assertDontSee('pricey-tech.com');
        $see(['niche' => 'AI'])->assertSee('pricey-tech.com')->assertDontSee('cheap-tech.com');
        $see(['status' => 'hot'])->assertSee('cheap-tech.com')->assertDontSee('pricey-tech.com');
        $see(['price_min' => 50, 'price_max' => 100])->assertSee('food-site.com')->assertDontSee('cheap-tech.com')->assertDontSee('pricey-tech.com');
        $see(['da_min' => 30, 'spam_max' => 10])->assertSee('pricey-tech.com')->assertDontSee('food-site.com')->assertDontSee('cheap-tech.com');
        $see(['link_type' => 'nofollow'])->assertSee('pricey-tech.com')->assertDontSee('cheap-tech.com');
        $see(['has_email' => 1])->assertDontSee('food-site.com')->assertSee('cheap-tech.com');
        $see(['search' => 'food'])->assertSee('food-site.com')->assertDontSee('cheap-tech.com');
        $see(['search' => '%'])->assertDontSee('food-site.com'); // LIKE wildcards are literal

        $see(['sort' => 'price_asc'])->assertSeeInOrder(['cheap-tech.com', 'food-site.com', 'pricey-tech.com']);
        $see(['sort' => 'price_desc'])->assertSeeInOrder(['pricey-tech.com', 'food-site.com', 'cheap-tech.com']);

        // Status chips count with the other filters applied.
        $response = $see(['spam_max' => 10]);
        $this->assertSame(1, $response->viewData('counts')['hot']);
        $this->assertSame(1, $response->viewData('counts')['cold']);
        $this->assertArrayNotHasKey('warm', $response->viewData('counts')->all());
    }

    public function test_bulk_status_and_delete(): void
    {
        $contacts = Contact::factory()->for($this->user)->count(3)->create();

        $this->actingAs($this->user)
            ->post(route('marketing.contacts.bulk'), ['ids' => [$contacts[0]->id, $contacts[1]->id], 'action' => 'hot'])
            ->assertSessionHas('success', '2 contacts marked Hot.');
        $this->assertSame(['hot', 'hot', 'cold'], $contacts->map->fresh()->pluck('status')->all());

        $this->post(route('marketing.contacts.bulk'), ['ids' => [$contacts[2]->id], 'action' => 'delete'])
            ->assertSessionHas('success', '1 contact deleted.');
        $this->assertSame(2, $this->user->contacts()->count());

        $this->post(route('marketing.contacts.bulk'), ['action' => 'hot'])->assertSessionHasErrors('ids');
    }

    public function test_bulk_niche_type_and_link(): void
    {
        Niche::create(['name' => 'Tech']);
        $contacts = Contact::factory()->for($this->user)->count(3)->create(['niche' => null, 'post_type' => null, 'link_type' => 'nofollow']);
        $other = Contact::factory()->create(['niche' => null]);
        $ids = [$contacts[0]->id, $contacts[1]->id, $other->id];

        $this->actingAs($this->user)->get(route('marketing.contacts.index'))
            ->assertSee('Set niche')->assertSee('<option value="Tech">Tech</option>', false);

        $this->post(route('marketing.contacts.bulk'), ['ids' => $ids, 'action' => 'niche', 'niche' => 'Tech'])
            ->assertSessionHas('success', '2 contacts: niche set to Tech.');
        $this->post(route('marketing.contacts.bulk'), ['ids' => $ids, 'action' => 'post_type', 'post_type' => 'guest_post'])
            ->assertSessionHas('success', '2 contacts: type set to Guest post.');
        $this->post(route('marketing.contacts.bulk'), ['ids' => $ids, 'action' => 'link_type', 'link_type' => 'dofollow'])
            ->assertSessionHas('success', '2 contacts: link set to Dofollow.');

        $fresh = $contacts->map->fresh();
        $this->assertSame(['Tech', 'Tech', null], $fresh->pluck('niche')->all());
        $this->assertSame(['guest_post', 'guest_post', null], $fresh->pluck('post_type')->all());
        $this->assertSame(['dofollow', 'dofollow', 'nofollow'], $fresh->pluck('link_type')->all());
        $this->assertNull($other->fresh()->niche); // never another user's contact

        // Only the admin's niches; empty clears it.
        $this->post(route('marketing.contacts.bulk'), ['ids' => $ids, 'action' => 'niche', 'niche' => 'Made up'])->assertSessionHasErrors('niche');
        $this->post(route('marketing.contacts.bulk'), ['ids' => [$contacts[0]->id], 'action' => 'niche', 'niche' => ''])
            ->assertSessionHas('success', '1 contact: niche cleared.');
        $this->assertNull($contacts[0]->fresh()->niche);
    }

    public function test_csv_import_matches_columns_by_name_and_reports_problems(): void
    {
        Contact::factory()->for($this->user)->create(['domain' => 'already.com', 'website' => 'https://already.com', 'emails' => ['old@already.com']]);

        $csv = "\xEF\xBB\xBF".implode("\n", [
            'Notes,Website URL,E-mail,DA,Domain Rating,Spam Score,Price,Link Type,Status,Traffic,Niche',
            '"Line one, with comma",https://www.first.com,"a@first.com; b@first.com",45,50,3%,$120,Do-follow,HOT,25k,SEO',
            ',second.com,wrong-email,150,,,,,,,',
            ',not a website,x@y.com,,,,,,,,',
            ',already.com,new@already.com,60,,,,,,,',
            ',first.com,dup@first.com,,,,,,,,',
            '',
        ]);

        $this->actingAs($this->user)
            ->post(route('marketing.contacts.import.store'), ['file' => UploadedFile::fake()->createWithContent('sites.csv', $csv)])
            ->assertRedirect(route('marketing.contacts.import.review'));

        // Nothing is saved before the user checks it.
        $this->assertSame(1, $this->user->contacts()->count());
        $this->get(route('marketing.contacts.import.review'))->assertOk()
            ->assertSee('sites.csv')->assertSee('No web link: skipped')->assertSee('Twice in file: skipped')
            ->assertSee('Already saved: skipped')->assertSee('Same site as row 2');

        $this->confirmImport()
            ->assertRedirect(route('marketing.contacts.import'))
            ->assertSessionHas('success', 'Import finished: 2 added, 3 skipped.');

        $first = $this->user->contacts()->where('domain', 'first.com')->sole();
        $this->assertSame(['a@first.com', 'b@first.com'], $first->emails);
        $this->assertSame([45, 50, 3, 25000], [$first->da, $first->dr, $first->spam_score, $first->traffic]);
        $this->assertSame('120.00', $first->price);
        $this->assertSame(['dofollow', 'hot', 'SEO', 'Line one, with comma'], [$first->link_type, $first->status, $first->niche, $first->notes]);

        $second = $this->user->contacts()->where('domain', 'second.com')->sole();
        $this->assertSame([], $second->emails);
        $this->assertNull($second->da);
        $this->assertSame('cold', $second->status);

        $messages = session('import_messages');
        $this->assertContains('Row 3 (second.com): "wrong-email" is not a valid email, left out.', $messages);
        $this->assertContains('Row 3 (second.com): DA "150" is not a number from 0 to 100, left empty.', $messages);
        $this->assertContains('Row 4: skipped, the website is missing or not a web address.', $messages);
        $this->assertContains('Row 6: skipped, first.com is already in this file (row 2).', $messages);
        $this->assertContains('1 already in your contacts: skipped (tick "Update contacts that already exist" to update them).', $messages);

        $this->assertSame(['old@already.com'], $this->user->contacts()->where('domain', 'already.com')->sole()->emails);
    }

    public function test_pasted_rows_from_excel_can_update_existing_contacts(): void
    {
        $saved = Contact::factory()->for($this->user)->create([
            'domain' => 'already.com', 'website' => 'https://already.com', 'emails' => ['old@already.com'], 'da' => 10, 'price' => 50,
        ]);

        $pasted = "website\temail\tDA\tprice\nalready.com\tnew@already.com\t60\t\nfresh.com\thi@fresh.com\t33\t75";

        $this->actingAs($this->user)
            ->post(route('marketing.contacts.import.store'), ['rows' => $pasted, 'update_existing' => '1'])
            ->assertRedirect(route('marketing.contacts.import.review'));
        $this->confirmImport()->assertSessionHas('success', 'Import finished: 1 added, 1 updated.');

        $saved->refresh();
        $this->assertSame(['old@already.com', 'new@already.com'], $saved->emails);
        $this->assertSame(60, $saved->da);
        $this->assertSame('50.00', $saved->price); // empty cell keeps the saved value
        $this->assertSame('75.00', $this->user->contacts()->where('domain', 'fresh.com')->sole()->price);
    }

    public function test_import_needs_a_website_column_and_a_real_file(): void
    {
        $this->actingAs($this->user);

        $this->post(route('marketing.contacts.import.store'), ['rows' => "Name,DA\nAli,4"])
            ->assertSessionHas('error', 'No web links found. Put each website in a column named "Web Link", or download the sample sheet to see how.');
        $this->post(route('marketing.contacts.import.store'), [])->assertSessionHasErrors('file');
        $this->post(route('marketing.contacts.import.store'), ['file' => UploadedFile::fake()->image('photo.png')])
            ->assertSessionHasErrors('file');

        $this->assertSame(0, Contact::count());
    }

    public function test_sample_csv_downloads_and_its_example_rows_are_skipped(): void
    {
        $this->actingAs($this->user);

        $response = $this->get(route('marketing.contacts.sample-csv'))->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="contacts-sample.csv"');
        $this->assertStringStartsWith("\xEF\xBB\xBF\"Web Name\",\"Web Link\",Type,DA,DR,SS,Price,Traffic", $response->getContent());

        $this->post(route('marketing.contacts.import.store'), ['rows' => $response->getContent()]);
        $this->get(route('marketing.contacts.import.review'))->assertSee('Example row: skipped');
        $this->confirmImport()->assertSessionHas('error', 'Import finished: 3 skipped.');
        $this->assertContains('3 example rows from the sample sheet (example.com) skipped: put your own websites in their place.', session('import_messages'));
        $this->assertSame(0, Contact::count());
    }

    public function test_contact_data_parsing(): void
    {
        $this->assertSame(['website' => 'https://example.com', 'domain' => 'example.com'], ContactData::website('example.com'));
        $this->assertSame('blog.example.co.uk', ContactData::website('http://WWW.Blog.Example.co.uk/page?x=1')['domain']);
        $this->assertNull(ContactData::website('ftp://example.com'));
        $this->assertNull(ContactData::website('localhost'));
        $this->assertSame(['valid' => ['sara@x.com', 'b@y.org'], 'invalid' => ['nope']], ContactData::emails('Sara <SARA@x.com>; mailto:b@y.org nope'));
        $this->assertSame(1200, ContactData::integer('1,200'));
        $this->assertSame(1500000, ContactData::integer('1.5M'));
        $this->assertNull(ContactData::integer('abc'));
        $this->assertSame('1250.50', ContactData::price('$1,250.50'));
        $this->assertSame('nofollow', ContactData::linkType('No-Follow'));
        $this->assertSame('warm', ContactData::status('Warm lead'));
    }
}
