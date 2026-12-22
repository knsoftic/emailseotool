<?php

namespace Tests\Feature\Panel;

use App\Models\Contact;
use App\Models\EmailAccount;
use App\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_finds_the_users_own_contacts_campaigns_templates_and_mailboxes(): void
    {
        $user = User::factory()->create();
        Contact::factory()->for($user)->create(['domain' => 'techtoday.com', 'site_name' => 'Tech Today', 'emails' => ['editor@techtoday.com']]);
        Contact::factory()->for($user)->create(['domain' => 'gardens.com', 'emails' => ['tech.lead@gardens.com']]);
        Contact::factory()->for($user)->create(['domain' => 'cooking.com', 'emails' => ['chef@cooking.com'], 'niche' => 'Food']);
        Contact::factory()->for($user)->create(['domain' => 'gadgets.com', 'emails' => ['a@gadgets.com'], 'niche' => 'Technology']);
        EmailTemplate::factory()->create(['user_id' => $user->id, 'name' => 'Tech pitch', 'subject' => 'Hello']);
        $user->campaigns()->create(['name' => 'Tech outreach', 'subject' => 'Hi', 'body' => 'x', 'per_hour' => 20, 'status' => 'completed']);
        EmailAccount::factory()->create(['user_id' => $user->id, 'email' => 'tech@shop.test']);

        // Another user's data is never shown.
        $other = User::factory()->create();
        Contact::factory()->for($other)->create(['domain' => 'tech-secret.com']);
        $other->campaigns()->create(['name' => 'Tech secret', 'subject' => 'x', 'body' => 'x', 'per_hour' => 20, 'status' => 'completed']);

        $page = $this->actingAs($user)->get(route('search', ['q' => ' TECH ']))->assertOk();
        $page->assertViewHas('total', 6)
            ->assertSee('Tech Today')->assertSee('gardens.com')->assertSee('gadgets.com')->assertDontSee('cooking.com')
            ->assertSee('Tech pitch')->assertSee('Tech outreach')->assertSee('tech@shop.test')
            ->assertDontSee('tech-secret.com')->assertDontSee('Tech secret');

        // Every page has the box at the top.
        $this->get(route('dashboard'))->assertSee('data-search-box', false);
    }

    public function test_short_or_unknown_words_get_a_helpful_answer(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->get(route('search'))->assertOk()->assertSee('Type at least 2 letters');
        $this->get(route('search', ['q' => 'a']))->assertOk()->assertViewHas('groups', null);
        $this->get(route('search', ['q' => '100%_x']))->assertOk()->assertSee('Nothing found for “100%_x”', false);
        $this->get(route('search', ['q' => str_repeat('a', 300)]))->assertOk()->assertViewHas('q', str_repeat('a', 100));
    }
}
