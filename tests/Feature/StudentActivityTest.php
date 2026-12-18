<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\Contact;
use App\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ConfirmsContactImports;
use Tests\TestCase;

class StudentActivityTest extends TestCase
{
    use ConfirmsContactImports;
    use RefreshDatabase;

    private Admin $admin;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = Admin::factory()->create();
        $this->student = User::factory()->create(['name' => 'Bilal Student']);
    }

    /** @return list<string> */
    private function actions(User $user): array
    {
        return $user->activityLogs()->orderBy('id')->pluck('description')->all();
    }

    public function test_student_actions_are_recorded(): void
    {
        $this->post('/login', ['email' => $this->student->email, 'password' => 'password'])->assertRedirect('/');

        $this->post(route('marketing.contacts.store'), ['website' => 'blog-one.com', 'status' => 'cold']);
        $contact = $this->student->contacts()->sole();
        $this->put(route('marketing.contacts.update', $contact->id), ['website' => 'blog-one.com', 'status' => 'hot']);
        $this->post(route('marketing.contacts.import.store'), ['rows' => "website\nblog-two.com\nblog-three.com"]);
        $this->confirmImport();
        $this->post(route('marketing.contacts.bulk'), ['ids' => $this->student->contacts()->pluck('id')->all(), 'action' => 'warm']);
        $this->post(route('marketing.templates.store'), ['name' => 'Pitch', 'subject' => 'Hi {{name}}', 'body' => '<p>Hello {{name}}</p>']);
        $this->delete(route('marketing.contacts.destroy', $contact->id));

        $this->assertSame([
            'Logged in',
            'Added contact blog-one.com',
            'Edited contact blog-one.com',
            'Imported contacts: 2 added',
            '3 contacts marked Warm: blog-one.com, blog-three.com, blog-two.com',
            'Created template "Pitch"',
            'Deleted contact blog-one.com',
        ], $this->actions($this->student));
        $this->assertFalse(ActivityLog::where('by_admin', true)->exists());
    }

    public function test_changes_made_by_an_admin_with_login_as_user_are_marked(): void
    {
        $this->actingAs($this->admin, 'admin')->post(route('admin.users.login-as', $this->student));
        $this->app['auth']->shouldUse('web'); // a real next request starts with the "web" guard
        $this->post(route('marketing.contacts.store'), ['website' => 'admin-added.com', 'status' => 'cold'])->assertRedirect();

        $log = $this->student->activityLogs()->sole();
        $this->assertTrue($log->by_admin);

        // Admin changes are not the student's work: still "no activity yet".
        $this->app['auth']->shouldUse('admin');
        $this->get(route('admin.activity.index'))->assertOk()
            ->assertSee('No activity yet')
            ->assertSee('Added contact admin-added.com')
            ->assertSee('by admin');
    }

    public function test_activity_page_shows_who_works_and_who_does_not(): void
    {
        $idle = User::factory()->create(['name' => 'Idle Student']);
        Contact::factory()->for($this->student)->count(3)->create(['status' => 'hot']);
        EmailTemplate::factory()->for($this->student)->create();
        $this->student->activityLogs()->create(['action' => 'contact.created', 'description' => 'Added contact news-site.com']);
        $idle->activityLogs()->create(['action' => 'login', 'description' => 'Logged in']);
        ActivityLog::where('user_id', $idle->id)->update(['created_at' => now()->subDays(20)]);

        $response = $this->actingAs($this->admin, 'admin')->get(route('admin.activity.index'))
            ->assertOk()
            ->assertSee('Bilal Student')
            ->assertSee('Idle Student')
            ->assertSee('Added contact news-site.com')
            ->assertSee('2 weeks ago');

        $bilal = $response->viewData('students')->firstWhere('id', $this->student->id);
        $this->assertSame([3, 3, 1, 1], [$bilal->contacts_count, $bilal->hot_contacts_count, $bilal->email_templates_count, $bilal->recent_activity_count]);
        $this->assertSame(['students' => 2, 'active' => 1, 'never' => 0, 'contacts' => 3, 'templates' => 1], $response->viewData('totals'));
        // The most recently active student comes first.
        $this->assertSame($this->student->id, $response->viewData('students')->first()->id);

        // Activity of one student, and of one kind.
        $this->get(route('admin.activity.index', ['user' => $idle->id]))->assertSee('Logged in')->assertDontSee('Added contact news-site.com');
        $this->get(route('admin.activity.index', ['type' => 'login']))->assertSee('Logged in')->assertDontSee('Added contact news-site.com');
        $this->get(route('admin.activity.index', ['search' => 'Idle']))->assertViewHas('students', fn ($students) => $students->total() === 1);
    }

    public function test_admin_sees_a_students_contacts_and_templates(): void
    {
        Contact::factory()->for($this->student)->create(['domain' => 'mine-hot.com', 'website' => 'https://mine-hot.com', 'status' => 'hot']);
        Contact::factory()->for($this->student)->create(['domain' => 'mine-cold.com', 'website' => 'https://mine-cold.com', 'status' => 'cold']);
        Contact::factory()->create(['domain' => 'someone-else.com']);
        $template = EmailTemplate::factory()->for($this->student)->create(['name' => 'Outreach v1', 'subject' => 'Post for {{domain}}', 'body' => '<p>Hi {{name}}</p><script>alert(1)</script>']);
        $otherTemplate = EmailTemplate::factory()->create();

        $this->actingAs($this->admin, 'admin');

        $this->get(route('admin.users.contacts', $this->student))->assertOk()
            ->assertSee('mine-hot.com')->assertSee('mine-cold.com')->assertDontSee('someone-else.com');
        $this->get(route('admin.users.contacts', [$this->student, 'status' => 'hot']))
            ->assertSee('mine-hot.com')->assertDontSee('mine-cold.com');
        $this->get(route('admin.users.contacts', [$this->student, 'search' => 'cold']))
            ->assertSee('mine-cold.com')->assertDontSee('mine-hot.com');

        $this->get(route('admin.users.templates', $this->student))->assertOk()->assertSee('Outreach v1');
        $this->get(route('admin.users.templates.show', [$this->student, $template]))->assertOk()
            ->assertSee(route('admin.users.templates.preview', [$this->student, $template]));

        $preview = $this->get(route('admin.users.templates.preview', [$this->student, $template]))->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertSee('Post for example.com')
            ->assertSee('Hi Alex', false)
            ->assertDontSee('<script>', false);
        $this->assertStringContainsString("default-src 'none'", $preview->headers->get('Content-Security-Policy'));

        // A template only opens under its own student.
        $this->get(route('admin.users.templates.show', [$this->student, $otherTemplate]))->assertNotFound();
        $this->get(route('admin.users.templates.preview', [$this->student, $otherTemplate]))->assertNotFound();

        $this->get(route('admin.users.show', $this->student))->assertOk()
            ->assertSee('Outreach')
            ->assertSee('Recent activity');
    }

    public function test_only_admins_open_the_activity_pages(): void
    {
        $template = EmailTemplate::factory()->for($this->student)->create();

        $this->get(route('admin.activity.index'))->assertRedirect(route('admin.login'));

        $this->actingAs($this->student);
        $this->get(route('admin.activity.index'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.users.contacts', $this->student))->assertRedirect(route('admin.login'));
        $this->get(route('admin.users.templates.preview', [$this->student, $template]))->assertRedirect(route('admin.login'));
    }
}
