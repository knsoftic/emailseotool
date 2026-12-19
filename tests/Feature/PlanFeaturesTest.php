<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Contact;
use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\Plan;
use App\Models\User;
use App\Services\Marketing\ContactImporter;
use App\Services\PlanAssigner;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::factory()->create();
    }

    public function test_the_seeder_makes_five_plans_with_free_as_the_default_and_can_run_again(): void
    {
        $this->seed(PlanSeeder::class);

        $this->assertSame(['Free', 'Starter', 'Pro', 'Business', 'Agency'], Plan::query()->orderBy('price')->pluck('name')->all());
        $this->assertSame('Free', Plan::default()->name);
        $this->assertSame('Free', Plan::default()->priceLabel());
        $this->assertSame('Rs 3,500 / 30 days', Plan::where('name', 'Pro')->first()->priceLabel());
        $this->assertNull(Plan::where('name', 'Agency')->first()->contact_limit);

        // An admin's change is kept, and the default is not moved back.
        Plan::where('name', 'Pro')->update(['price' => 4000]);
        Plan::where('name', 'Starter')->first()->makeDefault();
        $this->seed(PlanSeeder::class);

        $this->assertSame(5, Plan::count());
        $this->assertSame(4000, Plan::where('name', 'Pro')->first()->price);
        $this->assertSame('Starter', Plan::default()->name);
        $this->assertSame(1, Plan::where('is_default', true)->count());
    }

    public function test_admin_saves_price_limits_and_one_default_plan(): void
    {
        $old = Plan::create(['name' => 'Old', 'storage_limit_mb' => 100, 'daily_send_limit' => 5, 'duration_days' => 30]);
        $old->makeDefault();

        $this->actingAs($this->admin, 'admin')->post(route('admin.plans.store'), [
            'name' => 'Gold', 'price' => '2500', 'storage_limit_mb' => '2048', 'daily_send_limit' => '100',
            'mailbox_limit' => '2', 'contact_limit' => '', 'duration_days' => '30', 'no_end' => '0', 'is_default' => '1',
        ])->assertRedirect(route('admin.plans.index'))->assertSessionHas('success', 'Plan "Gold" created. It is the default plan: every new user gets it.');

        $gold = Plan::where('name', 'Gold')->first();
        $this->assertSame(2500, $gold->price);
        $this->assertSame(2, $gold->mailbox_limit);
        $this->assertNull($gold->contact_limit, 'empty = no limit');
        $this->assertTrue($gold->is_default);
        $this->assertFalse($old->fresh()->is_default, 'only one default');

        $this->get(route('admin.plans.index'))->assertOk()->assertSee('Rs 2,500')->assertSee('Default')->assertSee('Unlimited');

        $this->post(route('admin.plans.store'), ['name' => 'Bad', 'price' => '-1', 'storage_limit_mb' => '100', 'daily_send_limit' => '1', 'mailbox_limit' => '0', 'duration_days' => '30'])
            ->assertSessionHasErrors(['price', 'mailbox_limit']);
    }

    public function test_a_new_user_gets_the_default_plan(): void
    {
        $this->seed(PlanSeeder::class);
        $free = Plan::default();

        // The form comes with the default plan chosen.
        $this->actingAs($this->admin, 'admin')->get(route('admin.users.create'))
            ->assertOk()->assertSee('Free (default)')->assertSee('<option value="'.$free->id.'" selected', false);

        $base = ['name' => 'Sana', 'username' => 'sana', 'email' => 'sana@example.com', 'is_active' => '1',
            'storage_limit_mb' => '9999', 'daily_send_limit' => '999'];

        // Without a plan field at all, the default plan is given.
        $this->post(route('admin.users.store'), $base)->assertRedirect();
        $user = User::where('username', 'sana')->first();
        $this->assertSame($free->id, $user->plan_id);
        $this->assertSame([500, 20, 1, 100, null], [$user->storage_limit_mb, $user->daily_send_limit, $user->mailbox_limit, $user->contact_limit, $user->expires_at]);

        // "No plan" chosen on purpose keeps the limits typed in.
        $this->post(route('admin.users.store'), ['plan_id' => '', 'username' => 'ali', 'email' => 'ali@example.com'] + $base)->assertRedirect();
        $this->assertNull(User::where('username', 'ali')->first()->plan_id);
        $this->assertSame(9999, User::where('username', 'ali')->first()->storage_limit_mb);

        $this->assertSame($free->id, app(PlanAssigner::class)->giveDefault(User::factory()->create())?->id);
    }

    public function test_the_mailbox_limit_stops_a_new_mailbox(): void
    {
        $user = User::factory()->create(['name' => 'Usman', 'storage_limit_mb' => 4096, 'mailbox_limit' => 1]);
        $domain = Domain::factory()->create(['name' => 'hunario.com']);
        $data = fn (string $local) => ['user_id' => $user->id, 'domain_id' => $domain->id, 'local_part' => $local, 'password' => '', 'password_confirmation' => '',
            'quota_mb' => '100', 'is_active' => '1', 'imap_enabled' => '1', 'smtp_enabled' => '1'];

        $this->actingAs($this->admin, 'admin')->post('/admin/email-accounts', $data('one'))->assertRedirect();
        $this->post('/admin/email-accounts', $data('two'))
            ->assertSessionHasErrors(['user_id' => 'Usman already has 1 mailbox, the most their plan allows. Give them a bigger plan or raise their mailbox limit on their page.']);
        $this->assertSame(1, EmailAccount::where('user_id', $user->id)->count());

        $this->get('/admin/email-accounts/create')->assertSee('mailbox limit reached');
        $this->get(route('admin.users.show', $user))->assertSee('1 of 1');
    }

    public function test_the_contact_limit_stops_new_contacts_and_imports(): void
    {
        $user = User::factory()->create(['contact_limit' => 3]);
        Contact::factory()->for($user)->create();

        // Import: 2 rows fit, the 3rd is skipped with a note.
        $result = app(ContactImporter::class)->import($user, "website\ntwo.com\nthree.com\nfour.com", false);
        $this->assertSame(2, $result['added']);
        $this->assertSame(1, $result['skipped']);
        $this->assertContains('1 new contact was not added: your plan allows 3 contacts. Delete some you no longer need, or ask the administrator for a bigger plan.', $result['messages']);
        $this->assertSame(3, $user->contacts()->count());

        // Adding one by hand is refused, and the page says why.
        $this->actingAs($user)->post(route('marketing.contacts.store'), ['website' => 'five.com', 'status' => 'cold'])
            ->assertSessionHas('error', 'You have 3 contacts, the most your plan allows. Delete some you no longer need, or ask the administrator for a bigger plan.');
        $this->assertSame(3, $user->contacts()->count());
        $this->get(route('marketing.contacts.create'))->assertSee('the most your plan allows');
        $this->get('/profile')->assertSee('3 of 3');

        // No limit: nothing stops them.
        $user->forceFill(['contact_limit' => null])->save();
        $this->assertSame(1, app(ContactImporter::class)->import($user, "website\nsix.com", false)['added']);
    }

    public function test_giving_a_plan_copies_the_new_limits_and_shows_its_price(): void
    {
        $this->seed(PlanSeeder::class);
        $user = User::factory()->create();
        $pro = Plan::where('name', 'Pro')->first();

        $this->actingAs($this->admin, 'admin')->post(route('admin.users.plan', $user), ['plan_id' => $pro->id])->assertRedirect();

        $user->refresh();
        $this->assertSame([5120, 300, 3, 5000], [$user->storage_limit_mb, $user->daily_send_limit, $user->mailbox_limit, $user->contact_limit]);
        $this->assertFalse($user->limitsDifferFromPlan());
        $this->get(route('admin.users.show', $user))->assertSee('Rs 3,500 / 30 days');

        $user->forceFill(['mailbox_limit' => 5])->save();
        $this->assertTrue($user->fresh()->limitsDifferFromPlan());
    }
}
