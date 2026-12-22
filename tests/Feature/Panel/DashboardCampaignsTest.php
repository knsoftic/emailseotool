<?php

namespace Tests\Feature\Panel;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\EmailAccount;
use App\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DashboardCampaignsTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $attributes */
    private function campaign(User $user, array $attributes = []): Campaign
    {
        $account = EmailAccount::factory()->create(['user_id' => $user->id]);
        $template = EmailTemplate::factory()->create(['user_id' => $user->id]);

        return $user->campaigns()->create($attributes + [
            'email_account_id' => $account->id,
            'email_template_id' => $template->id,
            'name' => 'Spring outreach',
            'subject' => 'Hello',
            'body' => '<p>Hi</p>',
            'per_hour' => 20,
            'status' => Campaign::STATUS_SENDING,
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function recipient(Campaign $campaign, array $attributes): void
    {
        $contact = Contact::factory()->create(['user_id' => $campaign->user_id]);
        $campaign->recipients()->create($attributes + [
            'contact_id' => $contact->id,
            'email' => Str::random(8).'@site.test',
            'domain' => $contact->domain,
            'token' => Str::random(40),
        ]);
    }

    public function test_the_dashboard_shows_how_the_campaigns_are_doing(): void
    {
        $this->travelTo(now()->setTime(12, 0));
        $user = User::factory()->create();
        $campaign = $this->campaign($user, ['name' => 'Spring outreach']);

        $this->recipient($campaign, ['status' => 'delivered', 'sent_at' => now()->subHour()]);
        $this->recipient($campaign, ['status' => 'replied', 'sent_at' => now()->subHours(2), 'replied_at' => now()->subMinutes(30),
            'reply_uid' => 41, 'reply_subject' => 'Re: Guest post', 'site_name' => 'Alpha Times', 'email_account_id' => $campaign->email_account_id]);
        $this->recipient($campaign, ['status' => 'sent', 'sent_at' => now()->subDays(3)]);
        $this->recipient($campaign, ['status' => 'pending']);

        // Another user's campaign is not counted.
        $other = $this->campaign(User::factory()->create(), ['name' => 'Not mine']);
        $this->recipient($other, ['status' => 'replied', 'sent_at' => now()->subHour(), 'replied_at' => now()->subMinutes(5)]);

        $page = $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $page->assertViewHas('campaignSentToday', 2)
            ->assertViewHas('repliesToday', 1)
            ->assertViewHas('runningCount', 1)
            ->assertViewHas('replyRate', 33.3);
        $page->assertSee('Spring outreach')->assertSee('3 of 4 processed')
            ->assertSee('Alpha Times')->assertSee('Re: Guest post')
            ->assertSee(route('mail.show', ['account' => $campaign->email_account_id, 'uid' => 41, 'folder' => 'INBOX']), false)
            ->assertDontSee('Not mine');
    }

    public function test_a_new_user_is_invited_to_start_a_campaign(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertViewHas('replyRate', null)
            ->assertSee('You have not sent a campaign yet.')
            ->assertSee('No replies yet.');
    }
}
