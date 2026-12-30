<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\EmailTemplate;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Roles the admin manages, and what a user with a role sees of the users who
 * belong to them: only what is ticked, and never anybody else's users.
 */
class RolesTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    private User $teacher;

    private User $student;

    private User $stranger;

    private EmailTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::factory()->create();
        $this->teacher = User::factory()->create(['name' => 'Ali Teacher', 'role' => User::ROLE_REQUESTER]);
        $this->student = User::factory()->create(['name' => 'Sara Khan', 'username' => 'sara', 'email' => 'sara@private.test', 'phone' => '+92 300 7654321']);
        $this->student->forceFill(['requester_id' => $this->teacher->id])->save();
        $this->stranger = User::factory()->create(['name' => 'Other Person']);
        $this->stranger->forceFill(['requester_id' => User::factory()->create(['role' => User::ROLE_REQUESTER])->id])->save();

        $domain = Domain::factory()->create(['name' => 'hunario.com']);
        $account = EmailAccount::factory()->create(['user_id' => $this->student->id, 'domain_id' => $domain->id, 'local_part' => 'sarabox']);
        Contact::factory()->create(['user_id' => $this->student->id, 'domain' => 'contact-site.test']);
        $this->template = EmailTemplate::factory()->create(['user_id' => $this->student->id, 'name' => 'Pitch of Sara', 'body' => '<p>Hello from Sara</p>']);
        $campaign = $this->student->campaigns()->create(['email_account_id' => $account->id, 'email_template_id' => $this->template->id, 'name' => 'January push',
            'subject' => 'Hi', 'body' => '<p>Hi</p>', 'filters' => [], 'send_to' => 'first', 'per_hour' => 20, 'status' => Campaign::STATUS_SENDING]);
        foreach (['replied', 'delivered', 'pending'] as $i => $status) {
            CampaignRecipient::forceCreate(['campaign_id' => $campaign->id, 'email' => "r{$i}@example.com", 'domain' => 'example.com', 'status' => $status, 'token' => str_pad((string) $i, 40, 'x')]);
        }
        foreach (['login' => 'Logged in', 'contact.created' => 'Added contact contact-site.test', 'template.created' => 'Created template "Pitch of Sara"',
            'campaign.created' => 'Created campaign "January push"', 'campaign.unsubscribed' => 'person@contact-site.test unsubscribed',
            'security.email_confirmed' => 'Confirmed the login email sara@private.test'] as $action => $text) {
            $this->student->activityLogs()->create(['action' => $action, 'description' => $text]);
        }
        $this->student->activityLogs()->create(['action' => 'login', 'description' => 'Opened by the office', 'by_admin' => true]);
    }

    /** @param list<string> $permissions */
    private function allow(array $permissions): void
    {
        Role::where('key', Role::TEACHER)->sole()->update(['permissions' => $permissions]);
        $this->teacher = $this->teacher->fresh();
    }

    /** @return array<string, string> permission => page of the student */
    private function pages(User $of): array
    {
        return [
            'team.messages' => route('my-users.emails', $of),
            'team.contacts' => route('my-users.contacts', $of),
            'team.templates' => route('my-users.templates', $of),
            'team.campaigns' => route('my-users.campaigns', $of),
            'team.activity' => route('my-users.activity', $of),
            'team.screen-time' => route('my-users.screen-time', $of),
        ];
    }

    public function test_the_teacher_role_starts_with_what_it_could_do_before(): void
    {
        $role = Role::sole();
        $this->assertSame(['requester', 'Teacher'], [$role->key, $role->name]);
        $this->assertSame(['users.request', 'mailboxes.request', 'templates.share', 'team.email', 'team.mailboxes'], $role->permissions);

        $this->actingAs($this->teacher)->get(route('my-users.index'))->assertOk()
            ->assertSee('sara@private.test')->assertSee('sarabox@hunario.com')->assertSee('Ask for a mailbox')->assertSee('Share a template');
        foreach ($this->pages($this->student) as $page) {
            $this->get($page)->assertForbidden();
        }
        $this->get(route('my-users.show', $this->student))->assertOk()->assertSee('+92 300 7654321')
            ->assertDontSee('Recent activity')->assertDontSee('Emails sent in all')->assertDontSee('Account ends');
    }

    public function test_each_permission_opens_only_its_own_page(): void
    {
        foreach (array_keys($this->pages($this->student)) as $permission) {
            $this->allow([$permission]);
            foreach ($this->pages($this->student) as $needed => $page) {
                $this->actingAs($this->teacher)->get($page)->assertStatus($needed === $permission ? 200 : 403);
            }
            $this->get(route('my-users.templates.show', [$this->student, $this->template]))->assertStatus($permission === 'team.templates' ? 200 : 403);
            $this->get(route('my-users.templates.preview', [$this->student, $this->template]))->assertStatus($permission === 'team.templates' ? 200 : 403);
        }
    }

    public function test_the_pages_show_the_students_data_read_only(): void
    {
        $this->allow(Role::permissionNames());
        $this->actingAs($this->teacher)->get(route('my-users.show', $this->student))->assertOk()
            ->assertSeeInOrder(['Overview', 'Emails', 'Contacts', 'Templates', 'Campaigns', 'Activity', 'Screen time'])
            ->assertSee('sarabox@hunario.com')->assertSee('Emails sent in all')->assertSee('Account ends')->assertSee('Logged in')
            ->assertDontSee('Opened by the office');
        $this->get(route('my-users.contacts', $this->student))->assertSee('contact-site.test');
        $this->get(route('my-users.contacts', [$this->student, 'search' => 'nothing-like-this']))->assertSee('No contacts match.');
        $this->get(route('my-users.templates', $this->student))->assertSee('Pitch of Sara')->assertSee(route('my-users.templates.show', [$this->student, $this->template]));
        $this->get(route('my-users.templates.preview', [$this->student, $this->template]))->assertSee('Hello from Sara')->assertHeader('Content-Security-Policy');
        $this->get(route('my-users.campaigns', $this->student))->assertSeeInOrder(['January push', 'sarabox@hunario.com', '2 / 3'])->assertDontSee('/admin/', false);
        $this->get(route('my-users.screen-time', [$this->student, 'days' => 30]))->assertSee('30 days')->assertDontSee('/admin/', false);
        $this->get(route('my-users.activity', $this->student))->assertSee('Added contact contact-site.test')->assertDontSee('Opened by the office');
    }

    public function test_a_teacher_never_reaches_somebody_elses_users(): void
    {
        $this->allow(Role::permissionNames());
        $theirs = EmailTemplate::factory()->create(['user_id' => $this->stranger->id]);

        foreach ([$this->stranger, $this->teacher] as $user) {
            foreach ([route('my-users.show', $user), ...array_values($this->pages($user)), route('my-users.mailbox.create', $user)] as $page) {
                $this->actingAs($this->teacher)->get($page)->assertNotFound();
            }
        }
        // Nor a stranger's template through the address of their own student.
        $this->get(route('my-users.templates.show', [$this->student, $theirs]))->assertNotFound();
        $this->get(route('my-users.templates.preview', [$this->student, $theirs]))->assertNotFound();

        // Moved to somebody else: gone at once.
        $this->student->forceFill(['requester_id' => $this->stranger->requester_id])->save();
        $this->get(route('my-users.show', $this->student))->assertNotFound();

        // The student sees nobody, also not themselves here.
        $this->actingAs($this->student->fresh())->get(route('my-users.show', $this->student))->assertForbidden();
        $this->get(route('my-users.contacts', $this->student))->assertForbidden();
    }

    public function test_hidden_data_does_not_show_up_somewhere_else(): void
    {
        $this->allow(['mailboxes.request', 'templates.share', 'team.campaigns', 'team.activity']);
        EmailTemplate::factory()->create(['user_id' => $this->teacher->id, 'name' => 'Mine']);
        $domain = Domain::sole();

        $this->actingAs($this->teacher)->post(route('my-users.mailbox.store', $this->student), ['domain_id' => $domain->id, 'local_part' => 'extra'])
            ->assertSessionHas('success', fn (string $text) => ! str_contains($text, 'sara@private.test'));

        foreach ([route('my-users.index'), route('my-users.show', $this->student), route('my-users.mailbox.create', $this->student),
            route('my-users.campaigns', $this->student), route('my-users.activity', $this->student), route('account-requests.index')] as $page) {
            $this->get($page)->assertOk()->assertDontSee('sara@private.test')->assertDontSee('sarabox@hunario.com')->assertDontSee('+92 300 7654321')
                ->assertDontSee('contact-site.test')->assertDontSee('Pitch of Sara');
        }
        $this->get(route('my-users.activity', $this->student))->assertSee('Logged in')->assertSee('January push');
    }

    public function test_what_a_role_may_not_do_is_closed(): void
    {
        $this->allow([]);
        $this->actingAs($this->teacher)->get(route('my-users.index'))->assertOk()->assertSee('Sara Khan')
            ->assertDontSee('Ask for')->assertDontSee('Share a template')->assertDontSee('Account Requests');
        $this->get(route('account-requests.index'))->assertForbidden();
        $this->get(route('account-requests.create'))->assertForbidden();
        $this->post(route('account-requests.store'), [])->assertForbidden();
        $this->post(route('my-users.templates.share'), [])->assertForbidden();
        $this->get(route('my-users.mailbox.create', $this->student))->assertForbidden();
        $this->post(route('my-users.mailbox.store', $this->student), [])->assertForbidden();

        // Only mailboxes: the list of requests is open, asking for new users is not.
        $this->allow(['mailboxes.request']);
        $this->actingAs($this->teacher)->get(route('account-requests.index'))->assertOk()->assertDontSee('New request');
        $this->get(route('account-requests.create'))->assertForbidden();
        $this->get(route('my-users.mailbox.create', $this->student))->assertOk();
    }

    public function test_the_admin_makes_a_role_gives_it_and_changes_it(): void
    {
        $this->actingAs($this->admin, 'admin')->get(route('admin.roles.index'))->assertOk()->assertSee('Teacher')->assertSee('Ask for new users');
        $this->get(route('admin.roles.create'))->assertOk()->assertSee('Screen time');
        $this->post(route('admin.roles.store'), ['name' => '  Senior   teacher ', 'description' => 'For the leads', 'permissions' => ['team.contacts', 'users.request', 'team.contacts']])
            ->assertRedirect(route('admin.roles.index'))->assertSessionHasNoErrors();
        $role = Role::where('name', 'Senior teacher')->sole();
        $this->assertSame(['users.request', 'team.contacts'], $role->permissions);
        $this->assertLessThanOrEqual(30, strlen($role->key));

        $this->get(route('admin.users.show', $this->stranger))->assertSee('Senior teacher');
        $this->patch(route('admin.users.role', $this->stranger), ['role' => $role->key])->assertSessionHas('success', 'Other Person now has the role "Senior teacher".');
        $this->get(route('admin.users.index', ['role' => $role->key]))->assertSee('Other Person')->assertDontSee('Sara Khan');
        $this->get(route('admin.users.show', $this->student))->assertSee('Other Person');
        $this->patch(route('admin.users.requester', $this->student), ['requester_id' => $this->stranger->id])->assertSessionHasNoErrors();

        $lead = $this->stranger->fresh();
        $this->actingAs($lead)->get('/')->assertSee('>Senior teacher</span>', false)->assertSee('My Users');
        $this->get(route('my-users.contacts', $this->student))->assertOk();

        // What the admin unticks is closed at the next click.
        $this->put(route('admin.roles.update', $role), ['name' => 'Lead', 'permissions' => ['users.request']])->assertSessionHasNoErrors();
        $this->actingAs($lead->fresh())->get(route('my-users.contacts', $this->student))->assertForbidden();
        $this->get('/')->assertSee('>Lead</span>', false);
    }

    public function test_role_form_refuses_wrong_input(): void
    {
        $this->actingAs($this->admin, 'admin');
        foreach ([['name' => ''], ['name' => 'user'], ['name' => 'Teacher'], ['name' => str_repeat('x', 41)]] as $input) {
            $this->post(route('admin.roles.store'), $input)->assertSessionHasErrors('name');
        }
        $this->post(route('admin.roles.store'), ['name' => 'Odd', 'permissions' => ['admin.everything']])->assertSessionHasErrors('permissions.0');
        $this->patch(route('admin.users.role', $this->student), ['role' => 'admin'])->assertSessionHasErrors('role');
        $this->assertSame(1, Role::count());

        // The built-in role can keep its own name.
        $this->put(route('admin.roles.update', Role::sole()), ['name' => 'Teacher'])->assertSessionHasNoErrors();
        $this->assertSame([], Role::sole()->permissions);
    }

    public function test_a_role_in_use_and_the_built_in_one_are_not_deleted(): void
    {
        $role = new Role(['name' => 'Lead', 'permissions' => []]);
        $role->key = 'role-abc';
        $role->save();
        $this->stranger->forceFill(['role' => 'role-abc'])->save();

        $this->actingAs($this->admin, 'admin')->delete(route('admin.roles.destroy', $role))->assertSessionHas('error');
        $this->delete(route('admin.roles.destroy', Role::where('key', Role::TEACHER)->sole()))->assertSessionHas('error');
        $this->assertSame(2, Role::count());

        $this->patch(route('admin.users.role', $this->stranger), ['role' => 'user']);
        $this->delete(route('admin.roles.destroy', $role))->assertSessionHas('success');
        $this->assertSame(['Teacher'], Role::pluck('name')->all());
    }

    public function test_only_admins_manage_roles(): void
    {
        $this->get(route('admin.roles.index'))->assertRedirect(route('admin.login'));
        $this->actingAs($this->teacher)->post(route('admin.roles.store'), ['name' => 'Mine', 'permissions' => Role::permissionNames()])->assertRedirect(route('admin.login'));
        $this->assertSame(1, Role::count());
    }
}
