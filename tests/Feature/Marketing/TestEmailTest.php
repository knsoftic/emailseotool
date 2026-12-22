<?php

namespace Tests\Feature\Marketing;

use App\Models\Contact;
use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\Webmail\MailStoreFactory;
use App\Services\Webmail\SmtpTransportFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeMailStore;
use Tests\Support\FakeWebmail;
use Tests\TestCase;

class TestEmailTest extends TestCase
{
    use RefreshDatabase;

    private FakeWebmail $webmail;

    private User $user;

    private EmailAccount $account;

    private FakeMailStore $box;

    private EmailTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mailserver.connected' => true, 'mailserver.imap_master.password' => 'secret']);
        $this->webmail = new FakeWebmail;
        $this->app->instance(MailStoreFactory::class, $this->webmail);
        $this->app->instance(SmtpTransportFactory::class, $this->webmail->transports());

        $this->user = User::factory()->create(['name' => 'Usman Ali', 'email' => 'usman.ali@gmail.test', 'daily_send_limit' => 100]);
        $domain = Domain::factory()->create(['name' => 'shop.test']);
        $this->account = EmailAccount::factory()->create([
            'user_id' => $this->user->id, 'domain_id' => $domain->id, 'local_part' => 'usman', 'email' => 'usman@shop.test',
        ]);
        $this->box = $this->webmail->store($this->account);
        $this->template = EmailTemplate::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Pitch',
            'subject' => 'Guest post for {{domain}}',
            'body' => '<p>Hi {{name}},</p><p>I would like to write for {{site_name}}.</p>',
        ]);
    }

    public function test_a_template_is_sent_to_the_users_own_login_email(): void
    {
        $contact = Contact::factory()->create(['user_id' => $this->user->id, 'domain' => 'alpha.test', 'site_name' => 'Alpha Times', 'contact_name' => 'Sara']);

        $this->actingAs($this->user)->get(route('marketing.templates.edit', $this->template))
            ->assertOk()->assertSee('Send a test email to yourself')->assertSee('usman.ali@gmail.test');

        $this->post(route('marketing.templates.test', $this->template), ['email_account_id' => $this->account->id, 'contact' => $contact->id])
            ->assertRedirect()
            ->assertSessionHas('success', 'Test email sent from usman@shop.test to usman.ali@gmail.test. Check that inbox (and its spam folder) in a minute.');

        $sent = $this->webmail->transport->sent;
        $this->assertCount(1, $sent);
        $email = $sent[0]->getOriginalMessage();
        $this->assertSame('usman.ali@gmail.test', $email->getTo()[0]->getAddress());
        $this->assertSame('usman@shop.test', $email->getFrom()[0]->getAddress());
        $this->assertSame('[Test] Guest post for alpha.test', $email->getSubject());
        $this->assertStringContainsString('Hi Sara', $email->getHtmlBody());
        $this->assertStringContainsString('In campaign emails, an unsubscribe link is added here.', $email->getHtmlBody());
        $this->assertCount(1, $this->box->mail['Sent']);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $this->user->id, 'action' => 'template.test']);

        // From the campaign form (JSON), with sample values.
        $this->postJson(route('marketing.templates.test', $this->template), ['email_account_id' => $this->account->id])
            ->assertOk()->assertJsonPath('message', 'Test email sent from usman@shop.test to usman.ali@gmail.test. Check that inbox (and its spam folder) in a minute.');
        $this->assertCount(2, $this->webmail->transport->sent);
    }

    public function test_only_own_templates_mailboxes_and_contacts_and_only_working_mailboxes(): void
    {
        $other = User::factory()->create();
        $otherTemplate = EmailTemplate::factory()->create(['user_id' => $other->id]);
        $otherBox = EmailAccount::factory()->create(['user_id' => $other->id]);
        $otherContact = Contact::factory()->create(['user_id' => $other->id]);

        $this->actingAs($this->user);
        $this->post(route('marketing.templates.test', $otherTemplate), ['email_account_id' => $this->account->id])->assertNotFound();
        $this->postJson(route('marketing.templates.test', $this->template), ['email_account_id' => $otherBox->id])
            ->assertStatus(422)->assertJsonValidationErrors('email_account_id');
        $this->postJson(route('marketing.templates.test', $this->template), ['email_account_id' => $this->account->id, 'contact' => $otherContact->id])
            ->assertStatus(422);

        $this->account->update(['smtp_enabled' => false]);
        $this->postJson(route('marketing.templates.test', $this->template), ['email_account_id' => $this->account->id])
            ->assertStatus(422)
            ->assertJsonPath('message', 'The test email was not sent: usman@shop.test cannot send email right now (disabled, or SMTP access is off).');

        $this->assertCount(0, $this->webmail->transport->sent);
        $this->get(route('marketing.templates.edit', $this->template))->assertSee('None of your mailboxes can send email right now');
    }

    public function test_the_daily_limit_counts_test_emails_too(): void
    {
        $this->user->update(['daily_send_limit' => 0]);

        $this->actingAs($this->user)
            ->post(route('marketing.templates.test', $this->template), ['email_account_id' => $this->account->id])
            ->assertSessionHas('error');
        $this->assertCount(0, $this->webmail->transport->sent);
    }
}
