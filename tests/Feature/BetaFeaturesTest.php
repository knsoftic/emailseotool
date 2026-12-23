<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AppSetting;
use App\Models\DomainMetric;
use App\Models\User;
use App\Services\Seo\DomainMetrics;
use App\Support\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BetaFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::factory()->create();
    }

    private function fakeApis(): void
    {
        Http::fake([
            'lsapi.seomoz.com/*' => fn (Request $r) => Http::response(['results' => array_map(
                fn (string $t) => ['page' => $t.'/', 'domain_authority' => $t === 'big.test' ? 91 : 22, 'page_authority' => 60, 'spam_score' => 3],
                $r->data()['targets'],
            )]),
            'api.ahrefs.com/*' => Http::response(['domain_rating' => ['domain_rating' => 77.4, 'ahrefs_rank' => 120]]),
            'openpagerank.com/*' => Http::response(['status_code' => 200, 'response' => [
                ['status_code' => 200, 'page_rank_decimal' => 6.54, 'rank' => '1520', 'domain' => 'big.test'],
                ['status_code' => 404, 'page_rank_decimal' => 0, 'rank' => null, 'domain' => 'small.test'],
            ]]),
        ]);
    }

    private function keys(): void
    {
        AppSetting::put('seo.moz_access_id', 'mozid');
        AppSetting::put('seo.moz_secret_key', 'mozsecret');
        AppSetting::put('seo.ahrefs_key', 'ahrefs-key');
        AppSetting::put('seo.opr_key', 'opr-key');
    }

    public function test_beta_features_are_only_for_beta_testers_until_made_public(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->get(route('seo.domain-metrics.index'))->assertNotFound();
        $this->actingAs($user)->get(route('dashboard'))->assertDontSee('Domain authority checker');

        // The admin makes the user a beta tester.
        $this->actingAs($this->admin, 'admin')->get(route('admin.beta-features.index'))->assertOk()
            ->assertSee('Beta Features')->assertSee('Domain authority checker')->assertSee('Make public');
        $this->post(route('admin.beta-features.testers.store'), ['user_id' => $user->id])->assertSessionHas('success');
        $this->assertTrue($user->fresh()->is_beta_tester);

        $this->actingAs($user->fresh())->get(route('dashboard'))->assertSee('SEO Tools')->assertSee('Domain authority checker');
        $this->get(route('seo.domain-metrics.index'))->assertOk()->assertSee('Beta');
        $this->actingAs($other)->get(route('seo.domain-metrics.index'))->assertNotFound();

        // Public: everyone, without the Beta badge.
        $this->actingAs($this->admin, 'admin')->patch(route('admin.beta-features.update', Features::DOMAIN_METRICS), ['public' => 1])->assertSessionHas('success');
        $this->assertTrue(Features::isPublic(Features::DOMAIN_METRICS));
        $this->actingAs($other)->get(route('seo.domain-metrics.index'))->assertOk()->assertDontSee('badge rounded-pill text-bg-warning align-middle', false);

        // Back in beta, and the tester removed.
        $this->actingAs($this->admin, 'admin')->patch(route('admin.beta-features.update', Features::DOMAIN_METRICS), ['public' => 0]);
        $this->actingAs($other)->get(route('seo.domain-metrics.index'))->assertNotFound();
        $this->actingAs($this->admin, 'admin')->delete(route('admin.beta-features.testers.destroy', $user))->assertSessionHas('success');
        $this->actingAs($user->fresh())->get(route('seo.domain-metrics.index'))->assertNotFound();

        $this->actingAs($this->admin, 'admin')->patch(route('admin.beta-features.update', 'no-such-feature'), ['public' => 1])->assertNotFound();
    }

    public function test_the_admin_switches_beta_on_a_users_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin, 'admin')->get(route('admin.users.show', $user))->assertSee('Beta tester')->assertSee('a beta tester? They will see the features', false);
        $this->patch(route('admin.users.beta', $user))->assertSessionHas('success');
        $this->assertTrue($user->fresh()->is_beta_tester);
        $this->patch(route('admin.users.beta', $user));
        $this->assertFalse($user->fresh()->is_beta_tester);
    }

    public function test_api_keys_are_stored_encrypted_and_never_shown(): void
    {
        $this->actingAs($this->admin, 'admin')->put(route('admin.beta-features.keys'), [
            'seo_moz_token' => 'moz-token-123', 'seo_opr_key' => 'opr-key-456', 'daily_limit' => 30,
        ])->assertRedirect(route('admin.beta-features.index').'#seo-keys');

        $this->assertSame('moz-token-123', AppSetting::get('seo.moz_token'));
        $this->assertSame('30', AppSetting::get('seo.daily_limit'));
        $raw = DB::table('app_settings')->where('key', 'seo.moz_token')->value('value');
        $this->assertStringNotContainsString('moz-token-123', $raw);
        $this->get(route('admin.beta-features.index'))->assertDontSee('moz-token-123')->assertDontSee('opr-key-456')->assertSee('Saved');

        // Empty keeps a key; "Remove" deletes it.
        $this->put(route('admin.beta-features.keys'), ['seo_moz_token' => '', 'remove' => ['seo_opr_key'], 'daily_limit' => 30]);
        $this->assertSame('moz-token-123', AppSetting::get('seo.moz_token'));
        $this->assertNull(AppSetting::get('seo.opr_key'));

        $this->put(route('admin.beta-features.keys'), ['daily_limit' => 0])->assertSessionHasErrors('daily_limit');
    }

    public function test_a_beta_tester_checks_websites(): void
    {
        $this->fakeApis();
        $this->keys();
        $user = User::factory()->create(['is_beta_tester' => true]);

        $this->actingAs($user)->post(route('seo.domain-metrics.check'), ['domains' => "https://www.Big.test/blog?x=1\nsmall.test, big.test"])
            ->assertRedirect(route('seo.domain-metrics.index'))->assertSessionHas('success');

        $big = DomainMetric::query()->where('domain', 'big.test')->firstOrFail();
        $this->assertSame([91, 60, 3, 77.4, 6.54, 1520], [$big->moz_da, $big->moz_pa, $big->moz_spam_score, $big->ahrefs_dr, $big->opr_score, $big->opr_rank]);
        $small = DomainMetric::query()->where('domain', 'small.test')->firstOrFail();
        $this->assertSame(22, $small->moz_da);
        $this->assertNull($small->opr_score);
        $this->assertNull($small->errors);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'lsapi.seomoz.com') && $r->hasHeader('Authorization', 'Basic '.base64_encode('mozid:mozsecret')));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'api.ahrefs.com') && $r->hasHeader('Authorization', 'Bearer ahrefs-key') && $r['target'] === 'big.test');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'openpagerank.com') && $r->hasHeader('API-OPR', 'opr-key'));
        $calls = count(Http::recorded());

        $this->get(route('seo.domain-metrics.index'))->assertOk()->assertSee('big.test')->assertSee('91')->assertSee('77.4')->assertSee('6.54')->assertSee('2 of 50 checks used');

        // Kept for a week: no new API calls, but it counts as a check.
        $this->post(route('seo.domain-metrics.check'), ['domains' => 'big.test']);
        $this->assertCount($calls, Http::recorded());
        $this->travel(8)->days();
        $this->post(route('seo.domain-metrics.check'), ['domains' => 'big.test']);
        $this->assertGreaterThan($calls, count(Http::recorded()));
    }

    public function test_checks_are_limited_and_checked_for_mistakes(): void
    {
        $this->fakeApis();
        $user = User::factory()->create(['is_beta_tester' => true]);

        $this->actingAs($user)->post(route('seo.domain-metrics.check'), ['domains' => 'big.test'])->assertSessionHasErrors('domains');
        Http::assertNothingSent();

        $this->keys();
        AppSetting::put('seo.daily_limit', '3');
        $this->post(route('seo.domain-metrics.check'), ['domains' => 'not a domain'])->assertSessionHasErrors('domains');
        $this->post(route('seo.domain-metrics.check'), ['domains' => implode("\n", array_map(fn ($i) => "site{$i}.test", range(1, 11)))])->assertSessionHasErrors('domains');
        $this->post(route('seo.domain-metrics.check'), ['domains' => "a.test\nb.test"])->assertSessionHasNoErrors();
        $this->post(route('seo.domain-metrics.check'), ['domains' => "c.test\nd.test"])->assertSessionHasErrors(['domains' => 'You can check 1 more website today.']);
    }

    public function test_api_problems_are_shown_without_keys(): void
    {
        Http::fake(['lsapi.seomoz.com/*' => Http::response(['message' => 'bad key mozsecret'], 401)]);
        AppSetting::put('seo.moz_access_id', 'mozid');
        AppSetting::put('seo.moz_secret_key', 'mozsecret');
        $user = User::factory()->create(['is_beta_tester' => true]);

        $this->actingAs($user)->post(route('seo.domain-metrics.check'), ['domains' => 'big.test'])->assertSessionHas('warning');
        $this->get(route('seo.domain-metrics.index'))->assertSee('Moz refused the API key.')->assertDontSee('mozsecret');

        $this->actingAs($this->admin, 'admin')->post(route('admin.beta-features.keys.test'))->assertSessionHas('warning');
    }

    public function test_domains_are_cleaned_up(): void
    {
        $this->assertSame('example.com', DomainMetrics::normalize('https://www.Example.com/path?x=1'));
        $this->assertSame('blog.example.co.uk', DomainMetrics::normalize('blog.example.co.uk:8080'));
        $this->assertSame('xn--bcher-kva.de', DomainMetrics::normalize('bücher.de'));
        $this->assertNull(DomainMetrics::normalize('localhost'));
        $this->assertNull(DomainMetrics::normalize('not a domain'));
        $this->assertNull(DomainMetrics::normalize('-bad-.com'));
    }
}
