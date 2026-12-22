<?php

namespace Tests\Feature;

use App\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Each rate limit counts only its own page: a busy page (the live contact
 * count, new-mail checks) must not use up the limit of another one.
 */
class ThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_limit_does_not_use_up_another(): void
    {
        $user = User::factory()->create();
        $template = EmailTemplate::factory()->create(['user_id' => $user->id]);
        $this->actingAs($user);

        // The campaign builder counts the contacts at every filter change.
        foreach (range(1, 15) as $i) {
            $this->getJson(route('marketing.campaigns.audience'))->assertOk();
        }

        // Still allowed: making the campaign (10 a minute) and a test email (6 a minute).
        $this->post(route('marketing.campaigns.store'), [])->assertSessionHasErrors('name');
        $this->postJson(route('marketing.templates.test', $template), [])->assertStatus(422);

        // Each limit still works on its own.
        foreach (range(1, 5) as $i) {
            $this->postJson(route('marketing.templates.test', $template), [])->assertStatus(422);
        }
        $this->postJson(route('marketing.templates.test', $template), [])->assertStatus(429);
        $this->post(route('marketing.campaigns.store'), [])->assertSessionHasErrors('name');
    }

    public function test_route_limits_all_have_their_own_name(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && preg_match('/^throttle:\d+,\d+/', $middleware)) {
                    $this->assertMatchesRegularExpression('/^throttle:\d+,\d+,[a-z.-]+:$/', $middleware, $route->getName().' needs its own limit name');
                }
            }
        }
    }
}
