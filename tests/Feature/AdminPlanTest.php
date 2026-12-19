<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\EmailAccount;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminPlanTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function plan(array $attributes = []): Plan
    {
        return Plan::create($attributes + [
            'name' => 'Basic',
            'storage_limit_mb' => 2048,
            'daily_send_limit' => 100,
            'duration_days' => 30,
        ]);
    }

    public function test_only_admins_reach_plans(): void
    {
        $this->get(route('admin.plans.index'))->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create())->get(route('admin.plans.index'))->assertRedirect(route('admin.login'));

        $user = User::factory()->create();
        $this->actingAs($user)->post(route('admin.users.plan', $user), ['plan_id' => $this->plan()->id])
            ->assertRedirect(route('admin.login'));
        $this->assertNull($user->fresh()->plan_id);
    }

    public function test_admin_creates_edits_and_deletes_plans(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->get(route('admin.plans.index'))->assertOk()->assertSee('No plans yet');
        $this->get(route('admin.plans.create'))->assertOk();

        $this->post(route('admin.plans.store'), [
            'name' => '  Pro  ', 'description' => 'Rs 5,000 a month', 'storage_limit_mb' => 10240, 'daily_send_limit' => 500, 'duration_days' => 365,
        ])->assertRedirect(route('admin.plans.index'))->assertSessionHas('success');
        $this->post(route('admin.plans.store'), [
            'name' => 'Lifetime', 'storage_limit_mb' => 1024, 'daily_send_limit' => 50, 'no_end' => 1,
        ])->assertSessionHasNoErrors();

        $pro = Plan::where('name', 'Pro')->sole();
        $this->assertSame(365, $pro->duration_days);
        $this->assertSame('1 year', $pro->durationLabel());
        $this->assertNull(Plan::where('name', 'Lifetime')->sole()->duration_days);

        // Same name, no length, bad numbers
        $this->post(route('admin.plans.store'), ['name' => 'pro', 'storage_limit_mb' => 5, 'daily_send_limit' => -1])
            ->assertSessionHasErrors(['name', 'storage_limit_mb', 'daily_send_limit', 'duration_days']);
        $this->assertSame(2, Plan::count());

        $this->get(route('admin.plans.index'))->assertOk()->assertSee('Pro')->assertSee('10 GB')->assertSee('No end date');

        $this->put(route('admin.plans.update', $pro), [
            'name' => 'Pro', 'storage_limit_mb' => 8192, 'daily_send_limit' => 400, 'duration_days' => 30,
        ])->assertRedirect(route('admin.plans.index'));
        $this->assertSame(8192, $pro->fresh()->storage_limit_mb);

        $this->delete(route('admin.plans.destroy', $pro))->assertSessionHas('success', 'Plan "Pro" deleted.');
        $this->assertModelMissing($pro);
    }

    public function test_giving_a_plan_sets_limits_and_end_date_and_the_same_plan_renews(): void
    {
        Carbon::setTestNow('2026-12-19 10:00:00');
        $this->actingAs(Admin::factory()->create(), 'admin');
        $plan = $this->plan();
        $user = User::factory()->create(['storage_limit_mb' => 100, 'daily_send_limit' => 5, 'expires_at' => null]);

        $this->post(route('admin.users.plan', $user), ['plan_id' => $plan->id])
            ->assertRedirect(route('admin.users.show', $user))
            ->assertSessionHas('success', "{$user->name} is now on the plan \"Basic\" until 18 Jan 2027.");

        $user->refresh();
        $this->assertSame($plan->id, $user->plan_id);
        $this->assertSame(2048, $user->storage_limit_mb);
        $this->assertSame(100, $user->daily_send_limit);
        $this->assertSame('2027-01-18 23:59:59', $user->expires_at->format('Y-m-d H:i:s'));

        // Renewing before the end adds the days to the current end date.
        Carbon::setTestNow('2027-01-10 09:00:00');
        $this->post(route('admin.users.plan', $user), ['plan_id' => $plan->id])
            ->assertSessionHas('success', "{$user->name}'s plan \"Basic\" renewed until 17 Feb 2027.");
        $this->assertSame('2027-02-17', $user->fresh()->expires_at->format('Y-m-d'));

        // After it ran out, the plan starts again from today and the user can log in again.
        Carbon::setTestNow('2027-03-01 09:00:00');
        $this->assertTrue($user->fresh()->isExpired());
        $this->post(route('admin.users.plan', $user), ['plan_id' => $plan->id]);
        $this->assertSame('2027-03-31', $user->fresh()->expires_at->format('Y-m-d'));
        $this->assertTrue($user->fresh()->canLogIn());

        // A plan with no end date clears the expiry.
        $forever = $this->plan(['name' => 'Forever', 'duration_days' => null]);
        $this->post(route('admin.users.plan', $user), ['plan_id' => $forever->id])
            ->assertSessionHas('success', "{$user->name} is now on the plan \"Forever\" with no end date.");
        $this->assertNull($user->fresh()->expires_at);

        $this->get(route('admin.users.show', $user))->assertOk()->assertSee('Forever');
        $this->get(route('admin.users.index'))->assertOk()->assertSee('Forever');
    }

    public function test_a_plan_smaller_than_the_users_mailboxes_is_refused(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $user = User::factory()->create(['storage_limit_mb' => 4096]);
        EmailAccount::factory()->for($user)->create(['quota_mb' => 3000]);
        $small = $this->plan(['name' => 'Small', 'storage_limit_mb' => 1024]);

        $this->post(route('admin.users.plan', $user), ['plan_id' => $small->id])->assertSessionHasErrors('plan_id');
        $this->post(route('admin.users.plan', $user), ['plan_id' => 999])->assertSessionHasErrors('plan_id');
        $this->assertNull($user->fresh()->plan_id);
        $this->assertSame(4096, $user->fresh()->storage_limit_mb);
    }

    public function test_new_user_with_a_plan_gets_the_plan_limits(): void
    {
        Carbon::setTestNow('2026-12-19 10:00:00');
        $this->actingAs(Admin::factory()->create(), 'admin');
        $plan = $this->plan();

        $this->get(route('admin.users.create'))->assertOk()->assertSee('Basic');

        $this->post(route('admin.users.store'), [
            'name' => 'Sana', 'username' => 'sana', 'email' => 'sana@example.com',
            'is_active' => 1, 'storage_limit_mb' => 50, 'daily_send_limit' => 1, 'plan_id' => $plan->id,
        ])->assertSessionHasNoErrors();

        $user = User::where('email', 'sana@example.com')->sole();
        $this->assertSame($plan->id, $user->plan_id);
        $this->assertSame(2048, $user->storage_limit_mb);
        $this->assertSame(100, $user->daily_send_limit);
        $this->assertSame('2027-01-18', $user->expires_at->format('Y-m-d'));
    }

    public function test_edited_plan_limits_can_be_given_to_its_users(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $plan = $this->plan();
        $fits = User::factory()->create(['name' => 'Ali', 'plan_id' => $plan->id, 'storage_limit_mb' => 2048, 'expires_at' => '2027-05-01 23:59:59']);
        $full = User::factory()->create(['name' => 'Bano', 'plan_id' => $plan->id, 'storage_limit_mb' => 2048]);
        EmailAccount::factory()->for($full)->create(['quota_mb' => 1500]);
        $other = User::factory()->create(['storage_limit_mb' => 2048]);

        $this->get(route('admin.plans.edit', $plan))->assertOk()->assertSee('2 users on this plan');

        $this->put(route('admin.plans.update', $plan), [
            'name' => 'Basic', 'storage_limit_mb' => 1024, 'daily_send_limit' => 250, 'duration_days' => 30, 'apply_to_users' => 1,
        ])->assertSessionHas('success', 'Plan "Basic" saved. New limits given to 1 user. Not changed, because their mailboxes already have more quota than the new storage: Bano.');

        $this->assertSame([1024, 250], [$fits->fresh()->storage_limit_mb, $fits->fresh()->daily_send_limit]);
        $this->assertSame('2027-05-01', $fits->fresh()->expires_at->format('Y-m-d'));
        $this->assertSame(2048, $full->fresh()->storage_limit_mb);
        $this->assertSame(2048, $other->fresh()->storage_limit_mb);

        // Deleting the plan keeps the users' limits.
        $this->delete(route('admin.plans.destroy', $plan))->assertSessionHas('success', 'Plan "Basic" deleted. Its 2 users keep their limits and end date.');
        $this->assertNull($fits->fresh()->plan_id);
        $this->assertSame(1024, $fits->fresh()->storage_limit_mb);
    }

    public function test_user_sees_their_plan(): void
    {
        $plan = $this->plan(['name' => 'Starter']);
        $user = User::factory()->create(['plan_id' => $plan->id]);

        $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee('Starter');
        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('Starter');
    }
}
