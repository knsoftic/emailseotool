<?php

namespace Tests\Feature\Marketing;

use App\Models\Campaign;
use App\Models\EmailAccount;
use App\Models\EmailTemplate;
use App\Models\SavedAudience;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CampaignCopyTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_a_campaign_can_be_copied_with_its_settings(): void
    {
        $first = EmailAccount::factory()->create(['user_id' => $this->user->id, 'email' => 'a@shop.test']);
        $second = EmailAccount::factory()->create(['user_id' => $this->user->id, 'email' => 'b@shop.test']);
        $third = EmailAccount::factory()->create(['user_id' => $this->user->id, 'email' => 'c@shop.test']);
        $template = EmailTemplate::factory()->create(['user_id' => $this->user->id, 'name' => 'Pitch']);
        $campaign = $this->user->campaigns()->create([
            'email_account_id' => $first->id, 'email_template_id' => $template->id, 'name' => 'Tech outreach',
            'subject' => 'Hi', 'body' => '<p>Hi</p>', 'per_hour' => 60, 'send_to' => 'all', 'status' => Campaign::STATUS_COMPLETED,
            'filters' => ['niches' => ['Tech'], 'da_min' => 30, 'outreach' => 'new', 'order' => 'traffic_desc'],
        ]);
        $campaign->senders()->attach([$first->id, $second->id]);

        $this->actingAs($this->user)->get(route('marketing.campaigns.report', $campaign))
            ->assertSee(route('marketing.campaigns.create', ['copy' => $campaign->id]), false);

        $page = $this->get(route('marketing.campaigns.create', ['copy' => $campaign->id]))->assertOk();
        $page->assertSee('A copy of')->assertSee('value="Tech outreach (copy)"', false)
            ->assertViewHas('filters', fn ($f) => $f['niches'] === ['Tech'] && $f['da_min'] === 30 && $f['outreach'] === 'new' && $f['order'] === 'traffic_desc')
            ->assertViewHas('chosenTemplate', $template->id)
            ->assertViewHas('defaults', fn ($d) => $d['accounts'] === [$first->id, $second->id] && $d['per_hour'] === 60 && $d['send_to'] === 'all');

        $html = $page->getContent();
        $this->assertMatchesRegularExpression('/value="'.$first->id.'" id="c-account-'.$first->id.'" checked/', $html);
        $this->assertMatchesRegularExpression('/value="'.$second->id.'" id="c-account-'.$second->id.'" checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="'.$third->id.'" id="c-account-'.$third->id.'" checked/', $html);

        // Another user's campaign is not copied.
        $other = User::factory()->create();
        $foreign = $other->campaigns()->create(['name' => 'Secret', 'subject' => 'x', 'body' => 'x', 'per_hour' => 20, 'status' => 'completed', 'filters' => ['niches' => ['Secret']]]);
        $this->get(route('marketing.campaigns.create', ['copy' => $foreign->id]))->assertOk()
            ->assertDontSee('A copy of')->assertViewHas('filters', fn ($f) => $f['niches'] === []);
    }

    public function test_filters_can_be_saved_picked_again_and_deleted(): void
    {
        $this->actingAs($this->user)->from(route('marketing.campaigns.create'))
            ->post(route('marketing.audiences.store'), [
                'audience_name' => '  Tech DA 30+ ',
                'name' => 'My campaign',
                'filters' => ['niches' => ['Tech'], 'da_min' => '30', 'outreach' => 'any', 'bogus' => 'x'],
            ])
            ->assertRedirect(route('marketing.campaigns.create'))
            ->assertSessionHas('success')
            ->assertSessionHasInput('name', 'My campaign');

        $saved = SavedAudience::sole();
        $this->assertSame('Tech DA 30+', $saved->name);
        $this->assertSame(['Tech'], $saved->filters['niches']);
        $this->assertSame(30, $saved->filters['da_min']);
        $this->assertArrayNotHasKey('bogus', $saved->filters);

        // The same name updates them.
        $this->post(route('marketing.audiences.store'), ['audience_name' => 'Tech DA 30+', 'filters' => ['da_min' => '40']]);
        $this->assertSame(40, SavedAudience::sole()->filters['da_min']);

        // A name is needed.
        $this->post(route('marketing.audiences.store'), ['audience_name' => ' '])->assertSessionHasErrors('audience_name');

        $page = $this->get(route('marketing.campaigns.create'))->assertOk()->assertSee('Tech DA 30+');
        $page->assertSee(route('marketing.campaigns.create', ['audience' => $saved->id]), false);
        $this->get(route('marketing.campaigns.create', ['audience' => $saved->id]))
            ->assertViewHas('filters', fn ($f) => $f['da_min'] === 40);

        // Only the owner can delete them.
        $other = User::factory()->create();
        $this->actingAs($other)->delete(route('marketing.audiences.destroy', $saved))->assertNotFound();
        $this->actingAs($this->user)->delete(route('marketing.audiences.destroy', $saved))->assertRedirect(route('marketing.campaigns.create'));
        $this->assertDatabaseCount('saved_audiences', 0);
    }

    public function test_there_is_a_limit_on_saved_filters(): void
    {
        foreach (range(1, SavedAudience::MAX_PER_USER) as $i) {
            $this->user->savedAudiences()->create(['name' => "Set {$i}", 'filters' => []]);
        }

        $this->actingAs($this->user)->post(route('marketing.audiences.store'), ['audience_name' => 'One more', 'filters' => []])
            ->assertSessionHasErrors('audience_name');
        $this->post(route('marketing.audiences.store'), ['audience_name' => 'Set 1', 'filters' => ['da_min' => 5]])
            ->assertSessionHasNoErrors();
    }
}
