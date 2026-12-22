<?php

namespace Tests\Feature\Panel;

use App\Models\Contact;
use App\Models\EmailAccount;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Support\Activity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GettingStartedTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_steps_are_ticked_from_what_the_user_did(): void
    {
        $user = User::factory()->create();

        $page = $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $page->assertSee('Getting started')->assertSee('0 of 7 done')
            ->assertSee('Your administrator creates your email address.')
            ->assertSee(route('marketing.contacts.import'), false);

        EmailAccount::factory()->create(['user_id' => $user->id, 'email' => 'me@shop.test']);
        Contact::factory()->for($user)->create();
        $template = EmailTemplate::factory()->create(['user_id' => $user->id]);
        Activity::record($user, 'template.test', 'Sent a test');
        $user->pageViews()->create(['route' => 'mail.index', 'path' => '/mail/1', 'started_at' => now(), 'last_seen_at' => now()]);

        $page = $this->get(route('dashboard'))->assertOk();
        $page->assertSee('5 of 7 done')->assertSee('You send and receive email as me@shop.test.')
            ->assertSee(route('marketing.campaigns.create'), false)
            ->assertViewHas('guideSteps', fn ($steps) => collect($steps)->where('done', false)->pluck('key')->all() === ['campaign', 'security']);

        // Every step done: the list goes away by itself.
        $user->campaigns()->create(['name' => 'First', 'subject' => 'x', 'body' => 'x', 'per_hour' => 20, 'status' => 'completed', 'email_template_id' => $template->id]);
        $user->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now()])->save();
        $this->assertTrue($user->fresh()->hasTwoFactor());
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Getting started')->assertViewHas('guideSteps', []);
    }

    public function test_the_list_can_be_hidden_and_shown_again(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->patch(route('profile.guide'), ['hidden' => '1'])->assertRedirect(route('dashboard'));
        $this->assertTrue($user->fresh()->settings->guide_hidden);
        $this->get(route('dashboard'))->assertDontSee('Getting started');
        $this->get(route('profile.edit'))->assertSee('The getting-started list is hidden');

        $this->patch(route('profile.guide'), ['hidden' => '0'])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertSee('Getting started');
        $this->get(route('profile.edit'))->assertDontSee('The getting-started list is hidden');
    }
}
