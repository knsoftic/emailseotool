<?php

namespace Tests\Feature\Marketing;

use App\Models\Contact;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\Marketing\TemplateRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailTemplateTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['name' => 'Usman Ali']);
    }

    public function test_guests_are_sent_to_the_login(): void
    {
        $template = EmailTemplate::factory()->for($this->user)->create();

        $this->get(route('marketing.templates.index'))->assertRedirect(route('login'));
        $this->get(route('marketing.templates.create'))->assertRedirect(route('login'));
        $this->get(route('marketing.templates.edit', $template))->assertRedirect(route('login'));
        $this->get(route('marketing.templates.preview', $template))->assertRedirect(route('login'));
    }

    public function test_user_creates_lists_edits_and_deletes_a_template(): void
    {
        $this->actingAs($this->user)->get(route('marketing.templates.index'))
            ->assertOk()->assertSee('No templates yet');

        $this->get(route('marketing.templates.create'))->assertOk()->assertSee('Insert placeholder')->assertSee('{{sender_name}}', false);

        $this->post(route('marketing.templates.store'), [
            'name' => 'Guest post pitch',
            'subject' => 'Guest post for {{domain}}',
            'body' => '<p>Hi {{name}},</p><p>I would like to write for <strong>{{website}}</strong>.</p>',
        ])->assertSessionHasNoErrors()->assertSessionHas('success', 'Template saved.');

        $template = $this->user->emailTemplates()->sole();
        $this->assertSame('Guest post for {{domain}}', $template->subject);
        $this->assertStringContainsString('<strong>{{website}}</strong>', $template->body);

        $this->get(route('marketing.templates.index'))->assertOk()
            ->assertSee('Guest post pitch')->assertSee('Guest post for {{domain}}', false);

        $this->get(route('marketing.templates.edit', $template))->assertOk()
            ->assertSee('Guest post pitch')->assertSee(route('marketing.templates.preview', $template));

        $this->put(route('marketing.templates.update', $template), [
            'name' => 'Pitch v2',
            'subject' => 'Write for {{domain}}?',
            'body' => '<p>Hello {{name}}</p>',
        ])->assertRedirect(route('marketing.templates.edit', $template))->assertSessionHasNoErrors();

        $this->assertSame('Pitch v2', $template->fresh()->name);
        $this->assertSame('<p>Hello {{name}}</p>', $template->fresh()->body);

        $this->delete(route('marketing.templates.destroy', $template))
            ->assertRedirect(route('marketing.templates.index'))
            ->assertSessionHas('success', 'Template "Pitch v2" deleted.');
        $this->assertDatabaseMissing('email_templates', ['id' => $template->id]);
    }

    public function test_fields_are_required_and_an_empty_text_is_refused(): void
    {
        $this->actingAs($this->user)
            ->post(route('marketing.templates.store'), ['name' => '', 'subject' => '', 'body' => ''])
            ->assertSessionHasErrors(['name', 'subject', 'body']);

        $this->post(route('marketing.templates.store'), ['name' => 'Empty', 'subject' => 'Hi', 'body' => '<p><br></p><p>&nbsp;</p>'])
            ->assertSessionHasErrors(['body' => 'Write the text of the email.']);

        $this->assertSame(0, EmailTemplate::count());
    }

    public function test_names_are_unique_per_user_only(): void
    {
        EmailTemplate::factory()->for($this->user)->create(['name' => 'Pitch']);
        $other = User::factory()->create();
        $mine = EmailTemplate::factory()->for($this->user)->create(['name' => 'Follow-up']);

        $this->actingAs($this->user)
            ->post(route('marketing.templates.store'), ['name' => 'Pitch', 'subject' => 'Hi', 'body' => '<p>Hi</p>'])
            ->assertSessionHasErrors(['name' => 'You already have a template with this name.']);

        // Saving a template under its own name is fine.
        $this->put(route('marketing.templates.update', $mine), ['name' => 'Follow-up', 'subject' => 'Again', 'body' => '<p>Hi</p>'])
            ->assertSessionHasNoErrors();

        $this->actingAs($other)
            ->post(route('marketing.templates.store'), ['name' => 'Pitch', 'subject' => 'Hi', 'body' => '<p>Hi</p>'])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, $other->emailTemplates()->count());
    }

    public function test_templates_of_other_users_are_not_found(): void
    {
        $theirs = EmailTemplate::factory()->create(['name' => 'Secret pitch']);

        $this->actingAs($this->user)->get(route('marketing.templates.index'))->assertDontSee('Secret pitch');
        $this->get(route('marketing.templates.edit', $theirs))->assertNotFound();
        $this->put(route('marketing.templates.update', $theirs), ['name' => 'Mine now', 'subject' => 'x', 'body' => '<p>x</p>'])->assertNotFound();
        $this->delete(route('marketing.templates.destroy', $theirs))->assertNotFound();
        $this->get(route('marketing.templates.preview', $theirs))->assertNotFound();

        $this->assertSame('Secret pitch', $theirs->fresh()->name);
    }

    public function test_preview_fills_placeholders_from_a_contact_and_escapes_them(): void
    {
        $template = EmailTemplate::factory()->for($this->user)->create([
            'subject' => 'Guest post for {{domain}}',
            'body' => '<p>Hi {{ Name }}, I like {{website}} ({{DA}}/{{dr}}, ${{price}}). {{unknown}} — {{sender_name}}</p>',
        ]);
        $contact = Contact::factory()->for($this->user)->create([
            'website' => 'https://blog.example.org',
            'domain' => 'blog.example.org',
            'contact_name' => '<b>Sara</b>',
            'da' => 41,
            'dr' => 57,
            'price' => 120,
        ]);

        $response = $this->actingAs($this->user)
            ->get(route('marketing.templates.preview', $template).'?contact='.$contact->id)
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertStringContainsString("default-src 'none'", $response->headers->get('Content-Security-Policy'));
        $html = $response->getContent();
        $this->assertStringContainsString('Guest post for blog.example.org', $html);
        $this->assertStringContainsString('Hi &lt;b&gt;Sara&lt;/b&gt;, I like https://blog.example.org (41/57, $120).', $html);
        $this->assertStringContainsString('{{unknown}}', $html);
        $this->assertStringContainsString('Usman Ali', $html);
        $this->assertStringNotContainsString('<b>Sara</b>', $html);
    }

    public function test_preview_without_contact_uses_sample_values_and_refuses_other_users_contacts(): void
    {
        $template = EmailTemplate::factory()->for($this->user)->create(['subject' => 'For {{domain}}', 'body' => '<p>Hi {{name}}</p>']);
        $theirContact = Contact::factory()->create();

        $this->actingAs($this->user)->get(route('marketing.templates.preview', $template))
            ->assertOk()->assertSee('For example.com', false)->assertSee('Hi Alex', false);

        $this->get(route('marketing.templates.preview', $template).'?contact='.$theirContact->id)->assertNotFound();
    }

    public function test_scripts_and_javascript_links_are_removed_on_save(): void
    {
        $this->actingAs($this->user)->post(route('marketing.templates.store'), [
            'name' => 'Unsafe',
            'subject' => 'Hi',
            'body' => '<p onclick="steal()">Hello <a href="javascript:alert(1)">click</a> <a href="https://example.com">site</a></p><script>alert(1)</script>',
        ])->assertSessionHasNoErrors();

        $body = $this->user->emailTemplates()->sole()->body;
        $this->assertStringNotContainsString('<script', $body);
        $this->assertStringNotContainsString('onclick', $body);
        $this->assertStringNotContainsString('javascript:', $body);
        $this->assertStringContainsString('href="https://example.com"', $body);
        $this->assertStringContainsString('Hello', $body);
    }

    public function test_renderer_is_case_insensitive_keeps_unknown_tags_and_has_sample_values(): void
    {
        $renderer = new TemplateRenderer;
        $template = new EmailTemplate([
            'subject' => '{{NAME}} & {{ domain }} {{nope}}',
            'body' => '<p>{{Name}} {{ niche }} {{nope}}</p>',
        ]);

        $sample = $renderer->render($template, null, $this->user);
        $this->assertSame('Alex & example.com {{nope}}', $sample['subject']);
        $this->assertSame('<p>Alex SEO {{nope}}</p>', $sample['html']);

        $contact = new Contact([
            'website' => 'https://a.test', 'domain' => 'a.test', 'contact_name' => '', 'niche' => 'Food & drink', 'emails' => [],
        ]);
        $filled = $renderer->render($template, $contact, $this->user);
        $this->assertSame('there & a.test {{nope}}', $filled['subject']);
        $this->assertSame('<p>there Food &amp; drink {{nope}}</p>', $filled['html']);
    }

    public function test_placeholder_menu_does_not_share_the_editor_hint_attribute(): void
    {
        // Quill puts its empty-editor hint in data-placeholder on the editor itself; the
        // insert menu must use its own attribute or every click in the editor inserts text.
        $this->actingAs($this->user)->get(route('marketing.templates.create'))->assertOk()
            ->assertSee('data-insert-tag="{{name}}"', false)
            ->assertDontSee('data-placeholder="{{', false)
            ->assertSee('js/template-editor.js?v=', false);

        $script = (string) file_get_contents(public_path('js/template-editor.js'));
        $this->assertStringContainsString("querySelectorAll('[data-insert-tag]')", $script);
        $this->assertStringNotContainsString("querySelectorAll('[data-placeholder]')", $script);
    }
}
