<?php

namespace Tests\Feature\Marketing;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\Marketing\CampaignSender;
use App\Services\Marketing\FollowUpSender;
use App\Services\Webmail\MailStoreFactory;
use App\Services\Webmail\SmtpTransportFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\FakeMailStore;
use Tests\Support\FakeWebmail;
use Tests\TestCase;

class FollowUpTest extends TestCase
{
    use RefreshDatabase;

    private FakeWebmail $webmail;

    private User $user;

    private EmailAccount $account;

    private FakeMailStore $box;

    private EmailTemplate $template;

    private EmailTemplate $nudge;

    private EmailTemplate $last;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mailserver.connected' => true, 'mailserver.imap_master.password' => 'secret']);
        Notification::fake();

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
            'user_id' => $this->user->id, 'name' => 'First email',
            'subject' => 'Guest post for {{domain}}', 'body' => '<p>Hi {{name}},</p><p>I would like to write for {{site_name}}.</p>',
        ]);
        $this->nudge = EmailTemplate::factory()->create([
            'user_id' => $this->user->id, 'name' => 'Gentle nudge',
            'subject' => 'Anything', 'body' => '<p>Hi {{name}}, did you see my email about {{site_name}}?</p>',
        ]);
        $this->last = EmailTemplate::factory()->create([
            'user_id' => $this->user->id, 'name' => 'Last try',
            'subject' => 'Anything', 'body' => '<p>Last note from me, {{name}}.</p>',
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function contact(array $attributes = []): Contact
    {
        return Contact::factory()->create(['user_id' => $this->user->id] + $attributes);
    }

    /**
     * A campaign with follow-ups (2 days, then 3 days) and one pending email per contact.
     *
     * @param  list<Contact>  $contacts
     */
    private function campaign(array $contacts): Campaign
    {
        $campaign = $this->user->campaigns()->create([
            'email_account_id' => $this->account->id,
            'email_template_id' => $this->template->id,
            'name' => 'Test campaign',
            'subject' => $this->template->subject,
            'body' => $this->template->body,
            'per_hour' => 120,
            'status' => Campaign::STATUS_SCHEDULED,
        ]);
        $campaign->senders()->attach($this->account->id);
        $campaign->followUps()->create(['position' => 1, 'email_template_id' => $this->nudge->id, 'wait_days' => 2, 'body' => $this->nudge->body]);
        $campaign->followUps()->create(['position' => 2, 'email_template_id' => $this->last->id, 'wait_days' => 3, 'body' => $this->last->body]);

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

    /** @return list<\Symfony\Component\Mime\Email> */
    private function sent(): array
    {
        return array_map(fn ($m) => $m->getOriginalMessage(), $this->webmail->transport->sent);
    }

    public function test_the_campaign_form_saves_follow_ups_from_the_users_own_templates(): void
    {
        $this->contact(['domain' => 'one.test', 'emails' => ['a@one.test']]);
        $form = [
            'name' => 'December outreach', 'email_template_id' => $this->template->id, 'email_account_ids' => [$this->account->id],
            'send_to' => 'first', 'per_hour' => 30, 'when' => 'now', 'filters' => ['outreach' => 'any'], 'confirm_consent' => '1',
        ];
        $this->actingAs($this->user);

        // Another user's template, or a wait over 30 days, is refused.
        $foreign = EmailTemplate::factory()->create(['user_id' => User::factory()->create()->id]);
        $this->post(route('marketing.campaigns.store'), $form + ['follow_ups' => [['template_id' => $foreign->id, 'wait_days' => 3]]])
            ->assertSessionHasErrors('follow_ups.0.template_id');
        $this->post(route('marketing.campaigns.store'), $form + ['follow_ups' => [['template_id' => $this->nudge->id, 'wait_days' => 31]]])
            ->assertSessionHasErrors('follow_ups.0.wait_days');
        $this->post(route('marketing.campaigns.store'), $form + ['follow_ups' => array_fill(0, 6, ['template_id' => $this->nudge->id, 'wait_days' => 2])])
            ->assertSessionHasErrors('follow_ups');
        $this->assertSame(0, Campaign::count());

        // Rows without a template are left out; the text is copied from the template.
        $this->post(route('marketing.campaigns.store'), $form + ['follow_ups' => [
            5 => ['template_id' => $this->nudge->id, 'wait_days' => 2],
            7 => ['template_id' => '', 'wait_days' => 4],
            9 => ['template_id' => $this->last->id, 'wait_days' => 5],
        ]])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, '2 follow-ups will go to contacts who do not reply'));

        $campaign = Campaign::sole();
        $this->assertSame([[1, $this->nudge->id, 2], [2, $this->last->id, 5]],
            $campaign->followUps->map(fn ($f) => [$f->position, $f->email_template_id, $f->wait_days])->all());
        $this->assertSame($this->nudge->body, $campaign->followUps[0]->body);

        // Editing the template later does not change a campaign already made.
        $this->nudge->update(['body' => '<p>Changed</p>']);
        $this->assertSame('<p>Hi {{name}}, did you see my email about {{site_name}}?</p>', $campaign->followUps()->first()->body);

        // "Copy" brings the follow-ups into the form.
        $this->get(route('marketing.campaigns.create', ['copy' => $campaign->id]))
            ->assertOk()->assertSee('Add follow-up')->assertSee('name="follow_ups[1][wait_days]" value="5"', false);
    }

    public function test_follow_ups_go_out_after_their_wait_in_the_same_conversation(): void
    {
        $campaign = $this->campaign([$this->contact(['domain' => 'a.test', 'site_name' => 'Alpha Times', 'contact_name' => 'Sara', 'emails' => ['sara@a.test']])]);
        $followUps = app(FollowUpSender::class);

        app(CampaignSender::class)->run();
        $recipient = $campaign->recipients()->sole();
        $first = $recipient->message_id;
        $this->assertTrue($recipient->next_follow_up_at->between(now()->addDays(2)->subMinute(), now()->addDays(2)->addMinute()));

        // Not yet.
        $this->assertSame(0, $followUps->run()['sent']);
        $this->travel(2)->days();
        $this->travel(1)->minutes();

        $this->assertSame(1, $followUps->run()['sent']);
        $mail = $this->sent()[1];
        $this->assertSame('Re: Guest post for a.test', $mail->getSubject());
        $this->assertStringContainsString('Hi Sara, did you see my email about Alpha Times?', $mail->getHtmlBody());
        $this->assertStringContainsString(route('marketing.unsubscribe', $recipient->token), $mail->getHtmlBody());
        $this->assertSame('<'.$first.'>', $mail->getHeaders()->get('In-Reply-To')->getBodyAsString());
        $this->assertSame('usman@shop.test', $mail->getFrom()[0]->getAddress());

        $recipient->refresh();
        $this->assertSame(1, $recipient->follow_ups_sent);
        $this->assertCount(1, $recipient->thread_ids);
        $this->assertTrue($recipient->next_follow_up_at->between(now()->addDays(3)->subMinute(), now()->addDays(3)->addMinute()));

        // The second one answers the first follow-up and lists the whole conversation.
        $this->travel(3)->days();
        $this->travel(1)->minutes();
        $this->assertSame(1, $followUps->run()['sent']);
        $mail = $this->sent()[2];
        $this->assertSame('Re: Guest post for a.test', $mail->getSubject());
        $this->assertStringContainsString('Last note from me, Sara.', $mail->getHtmlBody());
        $this->assertSame('<'.$recipient->thread_ids[0].'>', $mail->getHeaders()->get('In-Reply-To')->getBodyAsString());
        $references = $mail->getHeaders()->get('References')->getBodyAsString();
        $this->assertStringContainsString($first, $references);
        $this->assertStringContainsString($recipient->thread_ids[0], $references);

        $recipient->refresh();
        $this->assertSame(2, $recipient->follow_ups_sent);
        $this->assertNull($recipient->next_follow_up_at);
        $this->assertNull($recipient->follow_up_stopped);

        // That was the last one.
        $this->travel(10)->days();
        $this->assertSame(0, $followUps->run()['sent']);
        $this->assertCount(3, $this->sent());

        $this->actingAs($this->user)->get(route('marketing.campaigns.report', $campaign))
            ->assertOk()->assertSee('Follow-ups')->assertSee('Gentle nudge')->assertSee('2 of 2 follow-ups sent');
    }

    public function test_a_reply_to_the_first_email_or_to_a_follow_up_stops_the_follow_ups(): void
    {
        $campaign = $this->campaign([
            $this->contact(['emails' => ['a@site-a.test']]),
            $this->contact(['emails' => ['b@site-b.test']]),
        ]);
        app(CampaignSender::class)->run();
        $a = $campaign->recipients()->where('email', 'a@site-a.test')->sole();

        // a answers the first email: found just before the follow-up would go.
        $this->box->add('INBOX', ['fromEmail' => 'someone@else.test', 'subject' => 'Re: Guest post', 'inReplyTo' => $a->message_id]);
        $this->travel(2)->days();
        $this->travel(1)->minutes();

        $stats = app(FollowUpSender::class)->run();
        $this->assertSame(1, $stats['sent']); // only b
        $a->refresh();
        $this->assertSame('replied', $a->status);
        $this->assertSame('replied', $a->follow_up_stopped);
        $this->assertNull($a->next_follow_up_at);

        // b answers the follow-up (In-Reply-To = the follow-up's Message-ID).
        $b = $campaign->recipients()->where('email', 'b@site-b.test')->sole();
        $this->box->add('INBOX', ['fromEmail' => 'other@else.test', 'subject' => 'Re: Re: Guest post', 'inReplyTo' => $b->thread_ids[0]]);
        $this->travel(3)->days();
        $this->travel(1)->minutes();

        $this->assertSame(0, app(FollowUpSender::class)->run()['sent']);
        $b->refresh();
        $this->assertSame('replied', $b->status);
        $this->assertSame('replied', $b->follow_up_stopped);
        $this->assertSame(1, $b->follow_ups_sent);
        $this->assertCount(3, $this->sent());
    }

    public function test_bounces_unsubscribes_and_the_daily_limit(): void
    {
        $campaign = $this->campaign([
            $this->contact(['emails' => ['a@site-a.test']]),
            $this->contact(['emails' => ['b@site-b.test']]),
        ]);
        app(CampaignSender::class)->run();
        [$a, $b] = [$campaign->recipients()->where('email', 'a@site-a.test')->sole(), $campaign->recipients()->where('email', 'b@site-b.test')->sole()];

        // a bounced: no follow-up. b unsubscribed.
        EmailLog::create(['email_account_id' => $this->account->id, 'direction' => 'out', 'message_id' => $a->message_id, 'to_email' => 'a@site-a.test', 'status' => 'bounced', 'smtp_response' => '550 User unknown']);
        app(\App\Services\Marketing\CampaignTracker::class)->deliveries();
        $this->assertSame('failed', $a->fresh()->follow_up_stopped);

        $this->post(route('marketing.unsubscribe', $b->token));
        $this->travel(2)->days();
        $this->travel(1)->minutes();

        $stats = app(FollowUpSender::class)->run();
        $this->assertSame(0, $stats['sent']);
        $this->assertSame('unsubscribed', $b->fresh()->follow_up_stopped);
        $this->assertCount(2, $this->sent());

        // The daily limit: the follow-up waits, nothing is lost.
        $other = $this->campaign([$this->contact(['emails' => ['c@site-c.test']])]);
        app(CampaignSender::class)->run();
        $this->travel(2)->days();
        $this->travel(1)->minutes();
        $this->user->update(['daily_send_limit' => 1]);
        DB::table('mail_send_counters')->insert(['user_id' => $this->user->id, 'day' => today()->toDateString(), 'sent' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(0, app(FollowUpSender::class)->run()['sent']);
        $c = $other->recipients()->sole();
        $this->assertNotNull($c->next_follow_up_at);
        $this->assertNull($c->follow_up_stopped);

        $this->user->update(['daily_send_limit' => 100]);
        $this->assertSame(1, app(FollowUpSender::class)->run()['sent']);
    }

    public function test_pausing_stopping_the_campaign_or_its_follow_ups(): void
    {
        $campaign = $this->campaign([$this->contact(['emails' => ['a@site-a.test']]), $this->contact(['emails' => ['b@site-b.test']])]);
        app(CampaignSender::class)->run();
        $this->travel(2)->days();
        $this->travel(1)->minutes();
        $this->actingAs($this->user);

        // Paused: follow-ups wait too.
        $campaign->update(['status' => Campaign::STATUS_PAUSED]);
        $this->assertSame(0, app(FollowUpSender::class)->run()['sent']);
        $this->assertSame(2, $campaign->recipients()->whereNotNull('next_follow_up_at')->count());

        // The "Stop follow-ups" button.
        $campaign->update(['status' => Campaign::STATUS_COMPLETED]);
        $this->post(route('marketing.campaigns.stop-follow-ups', $campaign))
            ->assertSessionHas('success', 'Follow-ups stopped: no more follow-ups go out for this campaign.');
        $this->assertSame(0, app(FollowUpSender::class)->run()['sent']);
        $this->assertSame(['stopped', 'stopped'], $campaign->recipients()->pluck('follow_up_stopped')->all());

        // Another user cannot stop them.
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->post(route('marketing.campaigns.stop-follow-ups', $campaign))->assertNotFound();

        // Stopping a campaign stops its follow-ups.
        $second = $this->campaign([$this->contact(['emails' => ['c@site-c.test']]), $this->contact(['emails' => ['d@site-d.test']])]);
        $second->update(['per_hour' => 60]);
        app(CampaignSender::class)->run();
        $this->actingAs($this->user)->post(route('marketing.campaigns.cancel', $second));
        $this->assertSame(['stopped'], $second->recipients()->where('status', 'sent')->pluck('follow_up_stopped')->all());
        $this->assertSame(0, CampaignRecipient::whereNotNull('next_follow_up_at')->count());
    }

    public function test_campaigns_without_follow_ups_send_none(): void
    {
        $campaign = $this->campaign([$this->contact()]);
        $campaign->followUps()->delete();
        $campaign->unsetRelation('followUps');

        app(CampaignSender::class)->run();
        $this->assertNull($campaign->recipients()->value('next_follow_up_at'));
        $this->travel(40)->days();
        $this->assertSame(0, app(FollowUpSender::class)->run()['sent']);
        $this->artisan('campaigns:send', ['--seconds' => 5])->assertSuccessful();
        $this->assertCount(1, $this->sent());
    }
}
