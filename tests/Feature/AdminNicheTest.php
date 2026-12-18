<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Contact;
use App\Models\Niche;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminNicheTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admins_reach_the_niche_list(): void
    {
        $this->get(route('admin.niches.index'))->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create())->get(route('admin.niches.index'))->assertRedirect(route('admin.login'));
    }

    public function test_admin_adds_renames_and_removes_niches(): void
    {
        $admin = Admin::factory()->create();
        $this->actingAs($admin, 'admin');

        $this->post(route('admin.niches.store'), ['name' => '  Entertainment  '])->assertSessionHas('success', 'Niche "Entertainment" added.');
        $this->post(route('admin.niches.store'), ['name' => 'news'])->assertSessionHasNoErrors();
        $this->post(route('admin.niches.store'), ['name' => 'NEWS'])->assertSessionHasErrors(['name' => '"NEWS" is already in the list.']);
        $this->post(route('admin.niches.store'), ['name' => ''])->assertSessionHasErrors('name');
        $this->assertSame(['Entertainment', 'news'], Niche::names());

        $news = Niche::where('name', 'news')->sole();
        $student = User::factory()->create();
        Contact::factory()->for($student)->count(2)->create(['niche' => 'news']);
        Contact::factory()->for($student)->create(['niche' => 'Entertainment']);

        $this->get(route('admin.niches.index'))->assertOk()->assertSee('2 contacts')->assertSee('1 contact');

        $this->put(route('admin.niches.update', $news), ['rename_'.$news->id => 'entertainment'])
            ->assertSessionHasErrors(['rename_'.$news->id => '"entertainment" is already in the list.']);
        $this->put(route('admin.niches.update', $news), ['rename_'.$news->id => 'News'])
            ->assertSessionHas('success', '"news" renamed to "News", also on 2 contacts.');
        $this->assertSame(2, Contact::where('niche', 'News')->count());

        $this->delete(route('admin.niches.destroy', $news))
            ->assertSessionHas('success', 'Niche "News" removed from the list. 2 contacts keep it until edited.');
        $this->assertSame(['Entertainment'], Niche::names());
        $this->assertSame(2, Contact::where('niche', 'News')->count());
    }

    public function test_students_choose_niches_from_the_list_and_keep_a_removed_one(): void
    {
        Niche::create(['name' => 'General']);
        $student = User::factory()->create();
        $this->actingAs($student);

        $this->get(route('marketing.contacts.create'))->assertOk()->assertSee('<option value="General"', false);

        $this->post(route('marketing.contacts.store'), ['website' => 'made-up.com', 'status' => 'cold', 'niche' => 'Gaming'])
            ->assertSessionHasErrors(['niche' => 'Choose a niche from the list.']);

        $contact = Contact::factory()->for($student)->create(['niche' => 'Old niche']);
        $this->get(route('marketing.contacts.edit', $contact->id))->assertOk()->assertSee('Old niche (no longer in the list)');
        $this->put(route('marketing.contacts.update', $contact->id), [
            'website' => $contact->website, 'status' => 'warm', 'niche' => 'Old niche', 'site_name' => 'My Site',
        ])->assertSessionHasNoErrors();
        $this->assertSame(['Old niche', 'My Site', 'warm'], [$contact->fresh()->niche, $contact->fresh()->site_name, $contact->fresh()->status]);
    }
}
