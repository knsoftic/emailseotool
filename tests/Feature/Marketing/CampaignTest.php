<?php

namespace Tests\Feature\Marketing;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Notifications\CampaignFinished;
use App\Services\Marketing\CampaignSender;
use App\Services\Marketing\CampaignTracker;
use App\Services\Webmail\MailStoreFactory;
use App\Services\Webmail\SmtpTransportFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\FakeMailStore;
use Tests\Support\FakeWebmail;
use Tests\TestCase;

class CampaignTest extends TestCase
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

        $this->user = User::factory()->create(['name' => 'Usman Ali', 'daily_send_limit' => 100]);
        $domain = Domain::factory()->create(['name' => 'shop.test']);
        $this->account = EmailAccount::factory()->create([
            'user_id' => $this->user->id, 'domain_id' => $domain->id, 'local_part' => 'usman', 'email' => 'usman@shop.test',
        ]);
        $this->box = $this->webmail->store($this->account);
        $this->template = EmailTemplate::factory()->create([
            'user_id' => $this->user->id,
            'subject' => 'Guest post for {{domain}}',
            'body' => '<p>Hi {{name}},</p><p>I would like to write for {{site_name}}.</p>',
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function contact(array $attributes = []): Contact
    {
        return Contact::factory()->create(['user_id' => $this->user->id] + $attributes);
    }

    /**
     * A campaign with one pending email per contact.
     *
     * @param  list<Contact>  $contacts
     * @param  array<string, mixed>  $attributes
     */
    private function campaign(array $contacts, array $attributes = []): Campaign
    {
        $campaign = $this->user->campaigns()->create($attributes + [
            'email_account_id' => $this->account->id,
            'email_template_id' => $this->template->id,
            'name' => 'Test campaign',
            'subject' => $this->template->subject,
            'body' => $this->template->body,
            'per_hour' => 120,
            'status' => Campaign::STATUS_SCHEDULED,
        ]);

        foreach ($contacts as $contact) {
            $campaign->recipients()->create([
                'contact_id' => $contact->id,
                'email' => $contact->emails[0],
                'domain' => $contact->domain,
                'site_name' => $contact->site_name,
                'status' => 'pending',
                'token' => Str::random(40),
            ]);
        }

        return $campaign;
    }

    /** @param array<string, mixed> $filters */
    private function audience(array $filters = []): array
    {
        return $this->actingAs($this->user)
            ->getJson(route('marketing.campaigns.audience', $filters))
            ->assertOk()
            ->json();
    }

    public function test_guests_and_other_users_cannot_reach_campaigns(): void
    {
        $campaign = $this->campaign([$this->contact()]);

        $this->get(route('marketing.campaigns.index'))->assertRedirect(route('login'));
        $this->get(route('marketing.campaigns.report', $campaign))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create());
        $this->get(route('marketing.campaigns.report', $campaign))->assertNotFound();
        $this->post(route('marketing.campaigns.pause', $campaign))->assertNotFound();
        $this->post(route('marketing.campaigns.resume', $campaign))->assertNotFound();
        $this->post(route('marketing.campaigns.cancel', $campaign))->assertNotFound();
        $this->getJson(route('marketing.campaigns.audience'))->assertOk()->assertJson(['count' => 0]);
    }

    public function test_the_filters_pick_the_right_contacts(): void
    {
        $match = $this->contact(['domain' => 'match.test', 'price' => null, 'traffic' => 5000, 'performance' => 80, 'da' => 40, 'dr' => 50, 'spam_score' => 3, 'niche' => 'News']);
        $this->contact(['domain' => 'priced.test', 'price' => 90, 'traffic' => 5000, 'performance' => 80, 'da' => 40, 'dr' => 50, 'spam_score' => 3, 'niche' => 'News']);
        $this->contact(['domain' => 'low-traffic.test', 'price' => null, 'traffic' => 100, 'performance' => 80, 'da' => 40, 'dr' => 50, 'spam_score' => 3, 'niche' => 'News']);
        $this->contact(['domain' => 'slow.test', 'price' => null, 'traffic' => 5000, 'performance' => 20, 'da' => 40, 'dr' => 50, 'spam_score' => 3, 'niche' => 'News']);
        $this->contact(['domain' => 'spammy.test', 'price' => null, 'traffic' => 5000, 'performance' => 80, 'da' => 40, 'dr' => 50, 'spam_score' => 40, 'niche' => 'News']);
        $this->contact(['domain' => 'other-niche.test', 'price' => null, 'traffic' => 5000, 'performance' => 80, 'da' => 40, 'dr' => 50, 'spam_score' => 3, 'niche' => 'Health']);
        $this->contact(['domain' => 'gone.test', 'price' => null, 'traffic' => 5000, 'performance' => 80, 'da' => 40, 'dr' => 50, 'spam_score' => 3, 'niche' => 'News', 'unsubscribed_at' => now()]);
        $this->contact(['domain' => 'no-email.test', 'emails' => [], 'price' => null, 'traffic' => 5000, 'performance' => 80, 'da' => 40, 'dr' => 50, 'spam_score' => 3, 'niche' => 'News']);
        Contact::factory()->create(['domain' => 'someone-elses.test', 'price' => null, 'niche' => 'News']);

        $data = $this->audience([
            'price' => 'none', 'traffic_min' => 1000, 'speed_min' => 50, 'da_min' => 30, 'dr_min' => 30, 'spam_max' => 10, 'niches' => ['News'],
        ]);

        $this->assertSame(1, $data['count']);
        $this->assertSame('match.test', $data['contacts'][0]['domain']);
        $this->assertSame(1, $data['emails']);
        $this->assertSame($match->id, $data['contacts'][0]['id']);

        // Without filters: all own contacts that can be emailed (not unsubscribed, with an email).
        $this->assertSame(6, $this->audience()['count']);
        $this->assertSame(1, $this->audience(['price' => 'has', 'price_max' => 100])['count']);
    }

    public function test_contacts_who_replied_or_were_emailed_are_kept_apart(): void
    {
        $replied = $this->contact(['domain' => 'replied.test']);
        $emailed = $this->contact(['domain' => 'emailed.test']);
        $this->contact(['domain' => 'new.test']);

        $old = $this->campaign([$replied, $emailed], ['status' => Campaign::STATUS_COMPLETED]);
        $old->recipients()->where('contact_id', $replied->id)->update(['status' => 'replied']);
        $old->recipients()->where('contact_id', $emailed->id)->update(['status' => 'delivered']);

        $domains = fn (string $outreach) => collect($this->audience(['outreach' => $outreach])['contacts'])->pluck('domain')->sort()->values()->all();

        $this->assertSame(['emailed.test', 'new.test'], $domains('not_replied'));
        $this->assertSame(['new.test'], $domains('new'));
        $this->assertSame(['emailed.test'], $domains('no_reply'));
        $this->assertSame(['replied.test'], $domains('replied'));
        $this->assertSame(['emailed.test', 'new.test', 'replied.test'], $domains('any'));

        // A contact still waiting in a running campaign is not added to a second one.
        $this->campaign([$this->contact(['domain' => 'waiting.test'])]);
        $this->assertNotContains('waiting.test', $domains('any'));
    }

    public function test_a_campaign_is_saved_with_one_row_per_email(): void
    {
        $this->contact(['domain' => 'one.test', 'emails' => ['a@one.test', 'b@one.test'], 'da' => 60]);
        $this->contact(['domain' => 'two.test', 'emails' => ['x@two.test'], 'da' => 50]);
        $this->contact(['domain' => 'dupe.test', 'emails' => ['x@two.test'], 'da' => 40]);

        $form = [
            'name' => 'December outreach',
            'email_template_id' => $this->template->id,
            'email_account_id' => $this->account->id,
            'send_to' => 'all',
            'per_hour' => 30,
            'when' => 'now',
            'filters' => ['outreach' => 'any'],
        ];

        $this->actingAs($this->user)->post(route('marketing.campaigns.store'), $form)
            ->assertSessionHasErrors('confirm_consent');

        $response = $this->post(route('marketing.campaigns.store'), $form + ['confirm_consent' => '1']);

        $campaign = Campaign::sole();
        $response->assertRedirect(route('marketing.campaigns.report', $campaign));
        $this->assertSame(['a@one.test', 'b@one.test', 'x@two.test'], $campaign->recipients()->orderBy('email')->pluck('email')->all());
        $this->assertSame('Guest post for {{domain}}', $campaign->subject);
        $this->assertSame(30, $campaign->per_hour);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $this->user->id, 'action' => 'campaign.created']);

        // While they wait in this campaign, the same contacts are not taken again.
        $this->post(route('marketing.campaigns.store'), ['filters' => ['outreach' => 'any', 'limit' => 1]] + $form + ['confirm_consent' => '1']);
        $this->assertSame(['x@two.test'], Campaign::latest('id')->first()->recipients()->pluck('email')->all()); // dupe.test, address already used once
        $this->post(route('marketing.campaigns.cancel', Campaign::latest('id')->first()));
        $this->post(route('marketing.campaigns.cancel', $campaign));

        // Only the first email, and the limit takes the best contacts first.
        $this->post(route('marketing.campaigns.store'), ['send_to' => 'first', 'filters' => ['outreach' => 'any', 'limit' => 1, 'order' => 'da_desc']] + $form + ['confirm_consent' => '1']);
        $this->assertSame(['a@one.test'], Campaign::latest('id')->first()->recipients()->pluck('email')->all());
    }

    public function test_a_campaign_cannot_use_another_users_template_or_mailbox_or_an_empty_list(): void
    {
        $this->contact();
        $other = User::factory()->create();
        $form = [
            'name' => 'X', 'send_to' => 'first', 'per_hour' => 30, 'when' => 'now', 'confirm_consent' => '1',
            'email_template_id' => EmailTemplate::factory()->create(['user_id' => $other->id])->id,
            'email_account_id' => EmailAccount::factory()->create(['user_id' => $other->id])->id,
        ];

        $this->actingAs($this->user)->post(route('marketing.campaigns.store'), $form)
            ->assertSessionHasErrors(['email_template_id', 'email_account_ids']);

        $this->post(route('marketing.campaigns.store'), [
            'email_template_id' => $this->template->id, 'email_account_id' => $this->account->id,
            'filters' => ['niches' => ['Nothing like this']],
        ] + $form)->assertSessionHasErrors('filters');

        $this->assertSame(0, Campaign::count());
    }

    public function test_a_scheduled_campaign_waits_for_its_time_in_the_users_timezone(): void
    {
        $this->user->settings()->updateOrCreate([], ['timezone' => 'Asia/Karachi']);
        $this->contact();
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00:00', config('app.timezone')));

        $this->actingAs($this->user)->post(route('marketing.campaigns.store'), [
            'name' => 'Later', 'email_template_id' => $this->template->id, 'email_account_id' => $this->account->id,
            'send_to' => 'first', 'per_hour' => 30, 'when' => 'later', 'scheduled_at' => '2026-12-21T09:30', 'confirm_consent' => '1',
        ])->assertSessionHasNoErrors();

        $campaign = Campaign::sole();
        $this->assertTrue($campaign->scheduled_at->equalTo(Carbon::parse('2026-12-21 09:30', 'Asia/Karachi')));

        app(CampaignSender::class)->run();
        $this->assertCount(0, $this->webmail->transport->sent);

        Carbon::setTestNow($campaign->scheduled_at->copy()->addMinute());
        app(CampaignSender::class)->run();
        $this->assertCount(1, $this->webmail->transport->sent);
        Carbon::setTestNow();
    }

    public function test_emails_go_out_at_the_campaign_speed_with_an_unsubscribe_link(): void
    {
        Notification::fake();
        $contacts = [
            $this->contact(['domain' => 'a.test', 'site_name' => 'Alpha Times', 'contact_name' => 'Sara', 'emails' => ['sara@a.test']]),
            $this->contact(['domain' => 'b.test', 'emails' => ['ed@b.test']]),
            $this->contact(['domain' => 'c.test', 'emails' => ['ed@c.test']]),
        ];
        $campaign = $this->campaign($contacts, ['per_hour' => 120]); // 2 a minute

        $sender = app(CampaignSender::class);
        $this->assertSame(['campaigns' => 1, 'sent' => 2, 'failed' => 0], $sender->run());

        $sent = $this->webmail->transport->sent;
        $this->assertCount(2, $sent);
        $first = $sent[0]->getOriginalMessage();
        $recipient = $campaign->recipients()->where('email', 'sara@a.test')->sole();

        $this->assertSame('Guest post for a.test', $first->getSubject());
        $this->assertStringContainsString('Hi Sara,', $first->getHtmlBody());
        $this->assertStringContainsString('write for Alpha Times', $first->getHtmlBody());
        $this->assertStringContainsString(route('marketing.unsubscribe', $recipient->token), $first->getHtmlBody());
        $this->assertSame('<'.route('marketing.unsubscribe', $recipient->token).'>', $first->getHeaders()->get('List-Unsubscribe')->getBodyAsString());
        $this->assertSame('List-Unsubscribe=One-Click', $first->getHeaders()->get('List-Unsubscribe-Post')->getBodyAsString());

        $this->assertSame('sent', $recipient->status);
        $this->assertNotNull($recipient->message_id);
        $this->assertNotNull($recipient->sent_at);
        $this->assertCount(2, $this->box->mail['Sent']); // copies in Sent

        // Too early for the next ones.
        $this->assertSame(0, $sender->run()['sent']);
        $this->assertSame(Campaign::STATUS_SENDING, $campaign->fresh()->status);

        $this->travel(61)->seconds();
        $this->assertSame(1, $sender->run()['sent']);
        $this->assertSame(Campaign::STATUS_COMPLETED, $campaign->fresh()->status);
        $this->assertSame(0, $campaign->recipients()->where('status', 'pending')->count());

        // The owner gets an email with the numbers.
        Notification::assertSentToTimes($this->user, CampaignFinished::class, 1);
        $mail = Notification::sent($this->user, CampaignFinished::class)->first()->toMail($this->user);
        $this->assertStringContainsString('has finished', $mail->subject);
        $this->assertContains('**Sent:** 3', $mail->introLines);
    }

    public function test_the_daily_limit_makes_the_campaign_wait_until_tomorrow(): void
    {
        $this->user->update(['daily_send_limit' => 5]);
        DB::table('mail_send_counters')->insert(['user_id' => $this->user->id, 'day' => today()->toDateString(), 'sent' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $campaign = $this->campaign([$this->contact()]);

        app(CampaignSender::class)->run();

        $campaign->refresh();
        $this->assertCount(0, $this->webmail->transport->sent);
        $this->assertStringContainsString('daily sending limit of 5 emails is used up', $campaign->notice);
        $this->assertTrue($campaign->next_send_at->isTomorrow());
        $this->assertSame('pending', $campaign->recipients()->value('status'));
    }

    public function test_a_refused_address_is_not_delivered_and_a_disabled_mailbox_pauses_the_campaign(): void
    {
        $this->webmail->transport->refuse = '5.1.1 <nobody@b.test>: Recipient address rejected';
        $campaign = $this->campaign([$this->contact(['emails' => ['nobody@b.test']])]);

        app(CampaignSender::class)->run();

        $recipient = $campaign->recipients()->sole();
        $this->assertSame('failed', $recipient->status);
        $this->assertStringContainsString('Recipient address rejected', $recipient->error);

        $this->webmail->transport->refuse = null;
        $this->account->update(['smtp_enabled' => false]);
        $second = $this->campaign([$this->contact()]);
        app(CampaignSender::class)->run();

        $this->assertSame(Campaign::STATUS_PAUSED, $second->fresh()->status);
        $this->assertStringContainsString('Sending is turned off for usman@shop.test', $second->fresh()->notice);
        $this->assertSame('pending', $second->recipients()->value('status'));
    }

    public function test_a_campaign_shares_its_emails_between_several_mailboxes_in_random_order(): void
    {
        $second = EmailAccount::factory()->create([
            'user_id' => $this->user->id, 'domain_id' => $this->account->domain_id, 'local_part' => 'sales', 'email' => 'sales@shop.test',
        ]);
        $other = EmailAccount::factory()->create(); // another user's mailbox
        foreach (range(1, 6) as $i) {
            $this->contact(['domain' => "site{$i}.test", 'emails' => ["ed@site{$i}.test"]]);
        }

        // The form offers all mailboxes, all ticked.
        $this->actingAs($this->user)->get(route('marketing.campaigns.create'))
            ->assertSee('name="email_account_ids[]" value="'.$this->account->id.'"', false)
            ->assertSee('name="email_account_ids[]" value="'.$second->id.'"', false)
            ->assertSee('in turn, in random order');

        $form = [
            'name' => 'Shared', 'email_template_id' => $this->template->id, 'send_to' => 'first', 'per_hour' => 120,
            'when' => 'now', 'filters' => ['outreach' => 'any'], 'confirm_consent' => '1',
        ];
        $this->post(route('marketing.campaigns.store'), $form + ['email_account_ids' => [$this->account->id, $other->id]])
            ->assertSessionHasErrors('email_account_ids');
        $this->post(route('marketing.campaigns.store'), $form + ['email_account_ids' => []])
            ->assertSessionHasErrors('email_account_ids');
        $this->post(route('marketing.campaigns.store'), $form + ['email_account_ids' => [$this->account->id, $second->id]])
            ->assertSessionHasNoErrors();

        $campaign = Campaign::sole();
        $this->assertSame(['sales@shop.test', 'usman@shop.test'], $campaign->senders->pluck('email')->all());

        $sender = app(CampaignSender::class);
        foreach (range(1, 3) as $minute) {
            $sender->run();
            $this->travel(61)->seconds();
        }

        // Every email went out, from one of the two, three each.
        $this->assertSame(0, $campaign->recipients()->where('status', 'pending')->count());
        $by = $campaign->recipients()->pluck('email_account_id')->countBy()->all();
        ksort($by);
        $this->assertSame([$this->account->id => 3, $second->id => 3], $by);
        $this->assertCount(3, $this->box->mail['Sent']);
        $this->assertCount(3, $this->webmail->store($second)->mail['Sent']);
        foreach ($this->webmail->transport->sent as $mail) {
            $recipient = $campaign->recipients()->where('email', $mail->getOriginalMessage()->getTo()[0]->getAddress())->sole();
            $this->assertSame($recipient->emailAccount->email, $mail->getOriginalMessage()->getFrom()[0]->getAddress());
        }

        // A reply is found in the mailbox that sent that email.
        $fromSales = $campaign->recipients()->where('email_account_id', $second->id)->first();
        $this->webmail->store($second)->add('INBOX', ['fromEmail' => $fromSales->email, 'subject' => 'Re: Guest post', 'inReplyTo' => $fromSales->message_id]);
        $this->assertSame(1, app(CampaignTracker::class)->run()['replied']);
        $this->assertSame('replied', $fromSales->fresh()->status);

        $report = $this->get(route('marketing.campaigns.report', $campaign))->assertOk();
        $report->assertSee('sales@shop.test, usman@shop.test')->assertSee('from sales@shop.test')
            ->assertSee(route('mail.show', ['account' => $second->id, 'uid' => $fromSales->fresh()->reply_uid, 'folder' => 'INBOX']), false);
        $this->get(route('marketing.campaigns.index'))->assertSee('sales@shop.test +1 more');

        // One mailbox switched off: the other carries on alone.
        $this->account->update(['smtp_enabled' => false]);
        $next = $this->campaign([$this->contact(['emails' => ['new@site9.test']])]);
        $next->senders()->attach([$this->account->id, $second->id]);
        $sender->run();
        $this->assertSame('sent', $next->recipients()->value('status'));
        $this->assertSame($second->id, $next->recipients()->value('email_account_id'));
    }

    public function test_delivered_bounced_and_replied_emails_are_found(): void
    {
        $campaign = $this->campaign([
            $a = $this->contact(['emails' => ['a@site-a.test']]),
            $b = $this->contact(['emails' => ['b@site-b.test']]),
            $c = $this->contact(['emails' => ['c@site-c.test']]),
            $d = $this->contact(['emails' => ['d@site-d.test']]),
            $e = $this->contact(['emails' => ['e@site-e.test']]),
        ]);
        foreach (['a', 'b', 'c', 'd', 'e'] as $letter) {
            $campaign->recipients()->where('email', "{$letter}@site-{$letter}.test")->update([
                'status' => 'sent', 'message_id' => "{$letter}1@shop.test", 'sent_at' => now()->subHour(),
            ]);
        }

        EmailLog::create(['email_account_id' => $this->account->id, 'direction' => 'out', 'message_id' => 'a1@shop.test', 'to_email' => 'a@site-a.test', 'status' => 'sent', 'smtp_response' => '250 OK']);
        EmailLog::create(['email_account_id' => $this->account->id, 'direction' => 'out', 'message_id' => 'b1@shop.test', 'to_email' => 'b@site-b.test', 'status' => 'bounced', 'smtp_response' => '550 5.1.1 User unknown']);

        // c answers (In-Reply-To), d's out-of-office does not count, e answers from a mail app without the headers.
        $this->box->add('INBOX', ['fromEmail' => 'c@site-c.test', 'subject' => 'Re: Guest post', 'inReplyTo' => 'c1@shop.test']);
        $this->box->add('INBOX', ['fromEmail' => 'd@site-d.test', 'subject' => 'Out of office', 'inReplyTo' => 'd1@shop.test', 'auto' => true]);
        $this->box->add('INBOX', ['fromEmail' => 'E@site-e.test', 'subject' => 'Price?']);
        $this->box->add('INBOX', ['fromEmail' => 'stranger@else.test', 'subject' => 'Hello']);

        $stats = app(CampaignTracker::class)->run();

        $this->assertSame(['delivered' => 1, 'failed' => 1, 'replied' => 2], $stats);
        $status = $campaign->recipients()->pluck('status', 'email');
        $this->assertSame('delivered', $status['a@site-a.test']);
        $this->assertSame('failed', $status['b@site-b.test']);
        $this->assertSame('replied', $status['c@site-c.test']);
        $this->assertSame('sent', $status['d@site-d.test']);
        $this->assertSame('replied', $status['e@site-e.test']);
        $this->assertStringContainsString('User unknown', $campaign->recipients()->where('email', 'b@site-b.test')->value('error'));
        $this->assertSame('Re: Guest post', $campaign->recipients()->where('email', 'c@site-c.test')->value('reply_subject'));

        // The report shows the replies apart, with a link to read them.
        $this->actingAs($this->user)->get(route('marketing.campaigns.report', ['campaign' => $campaign, 'tab' => 'replied']))
            ->assertOk()
            ->assertSee('c@site-c.test')
            ->assertSee('Read reply')
            ->assertDontSee('a@site-a.test');
        $this->get(route('marketing.campaigns.report', ['campaign' => $campaign, 'tab' => 'failed']))
            ->assertSee('b@site-b.test')->assertSee('User unknown')->assertDontSee('c@site-c.test');
    }

    public function test_unsubscribing_stops_every_campaign_email_to_that_contact(): void
    {
        $contact = $this->contact(['emails' => ['owner@blog.test']]);
        $first = $this->campaign([$contact], ['status' => Campaign::STATUS_COMPLETED]);
        $first->recipients()->update(['status' => 'delivered']);
        $token = $first->recipients()->value('token');
        $second = $this->campaign([$contact]);

        // Opening the link (also by a link scanner) changes nothing.
        $this->get(route('marketing.unsubscribe', $token))->assertOk()->assertSee('Unsubscribe?')->assertSee('owner@blog.test');
        $this->assertNull($contact->fresh()->unsubscribed_at);

        $this->post(route('marketing.unsubscribe.store', $token))->assertOk()->assertSee('You are unsubscribed');

        $this->assertNotNull($contact->fresh()->unsubscribed_at);
        $this->assertSame('unsubscribed', $first->recipients()->value('status'));
        $this->assertSame('unsubscribed', $second->recipients()->value('status'));
        app(CampaignSender::class)->run();
        $this->assertCount(0, $this->webmail->transport->sent);
        $this->assertSame(0, $this->audience(['outreach' => 'any'])['count']);

        $this->get(route('marketing.unsubscribe', str_repeat('x', 40)))->assertOk()->assertSee('This link does not work');
    }

    public function test_one_click_unsubscribe_from_a_mail_program_needs_no_csrf_token(): void
    {
        $contact = $this->contact(['emails' => ['one@site.test', 'two@site.test']]);
        $campaign = $this->campaign([$contact]);
        $campaign->recipients()->create(['contact_id' => $contact->id, 'email' => 'two@site.test', 'domain' => $contact->domain, 'status' => 'pending', 'token' => Str::random(40)]);
        $token = $campaign->recipients()->where('email', 'one@site.test')->value('token');

        // (Laravel skips CSRF checks in tests; the route has no CSRF middleware, checked by hand on the server.)
        $this->post(route('marketing.unsubscribe.store', $token), ['List-Unsubscribe' => 'One-Click'])->assertOk();

        // The contact's other email in the campaign is not sent either.
        $this->assertSame(['unsubscribed', 'unsubscribed'], $campaign->recipients()->pluck('status')->all());
    }

    public function test_pause_resume_and_stop(): void
    {
        $campaign = $this->campaign([$this->contact(), $this->contact()]);
        $this->actingAs($this->user);

        $this->post(route('marketing.campaigns.pause', $campaign))->assertSessionHas('success');
        app(CampaignSender::class)->run();
        $this->assertCount(0, $this->webmail->transport->sent);

        $this->post(route('marketing.campaigns.resume', $campaign))->assertSessionHas('success');
        $this->assertSame(Campaign::STATUS_SCHEDULED, $campaign->fresh()->status);
        $campaign->update(['per_hour' => 60]);
        app(CampaignSender::class)->run();
        $this->assertCount(1, $this->webmail->transport->sent);

        $this->post(route('marketing.campaigns.cancel', $campaign))->assertSessionHas('success', 'Campaign stopped. 1 email that was still waiting will not be sent.');
        $this->assertSame(Campaign::STATUS_CANCELLED, $campaign->fresh()->status);
        $this->assertSame(['cancelled', 'sent'], $campaign->recipients()->orderBy('status')->pluck('status')->all());

        $this->get(route('marketing.campaigns.index'))->assertOk()->assertSee('Test campaign')->assertSee('Stopped');
    }

    public function test_the_builder_page_lists_templates_mailboxes_and_niches(): void
    {
        $this->contact(['niche' => 'Travel']);

        $this->actingAs($this->user)->get(route('marketing.campaigns.create'))
            ->assertOk()
            ->assertSee($this->template->name)
            ->assertSee('usman@shop.test')
            ->assertSee('Travel')
            ->assertSee('No price yet')
            ->assertSee('Never emailed before');
    }
}
