<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AppSetting;
use App\Models\SeoApiProvider;
use App\Services\Seo\DomainMetrics;
use App\Services\Seo\RapidApiPool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RapidApiSourcesTest extends TestCase
{
    use RefreshDatabase;

    private const MOZ_HOST = 'moz-da-pa-spam-score.p.rapidapi.com';

    private const MOZ8_HOST = 'moz8.p.rapidapi.com';

    private const DR_HOST = 'ahrefs-domain-research.p.rapidapi.com';

    protected function setUp(): void
    {
        parent::setUp();
        AppSetting::put(RapidApiPool::KEY_SETTING, 'rapid-key');
    }

    private function provider(string $host): SeoApiProvider
    {
        return SeoApiProvider::query()->where('host', $host)->firstOrFail();
    }

    private function enable(string $host, array $extra = []): SeoApiProvider
    {
        $provider = $this->provider($host);
        $provider->forceFill(['enabled' => true] + $extra)->save();

        return $provider;
    }

    private function fakeOk(): void
    {
        Http::fake([
            self::MOZ_HOST.'/*' => Http::response(['domain_authority' => 45, 'page_authority' => '38', 'spam_score' => '2%']),
            self::MOZ8_HOST.'/*' => Http::response(['data' => ['mozDA' => '50', 'mozPA' => 41, 'mozSpam' => 1]]),
            self::DR_HOST.'/*' => Http::response(['data' => ['domain_rating' => 61.5, 'ahrefs_rank' => 12000]]),
        ]);
    }

    public function test_the_sources_fill_da_pa_spam_and_dr_with_one_rapidapi_key(): void
    {
        $this->assertSame(11, SeoApiProvider::query()->count());
        $this->enable(self::MOZ_HOST);
        $this->enable(self::DR_HOST);
        $this->fakeOk();

        $metrics = app(DomainMetrics::class);
        $this->assertTrue($metrics->sources()['moz']);
        $this->assertTrue($metrics->sources()['ahrefs']);

        $m = $metrics->lookup(['site.test'])['site.test'];
        $this->assertSame(45, $m->moz_da);
        $this->assertSame(38, $m->moz_pa);
        $this->assertSame(2, $m->moz_spam_score);
        $this->assertSame(61.5, $m->ahrefs_dr);
        $this->assertNull($m->errors);

        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://'.self::MOZ_HOST.'/dapa?domain=site.test')
            && $r->hasHeader('X-RapidAPI-Key', 'rapid-key') && $r->hasHeader('X-RapidAPI-Host', self::MOZ_HOST));
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://'.self::DR_HOST.'/basic-metrics?url=site.test'));
        $this->assertSame(1, $this->provider(self::MOZ_HOST)->used);
        $this->assertSame(1, $this->provider(self::DR_HOST)->used);
    }

    public function test_the_load_is_shared_between_sources(): void
    {
        $this->enable(self::MOZ_HOST, ['quota' => 100]);
        $this->enable(self::MOZ8_HOST, ['quota' => 100]);
        $this->fakeOk();

        $domains = array_map(fn (int $i) => "site{$i}.test", range(1, 30));
        app(DomainMetrics::class)->lookup($domains);

        $a = $this->provider(self::MOZ_HOST)->used;
        $b = $this->provider(self::MOZ8_HOST)->used;
        $this->assertSame(30, $a + $b);
        $this->assertGreaterThan(0, $a);
        $this->assertGreaterThan(0, $b);
    }

    public function test_a_source_pauses_when_its_limit_is_used_and_starts_again_next_month(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 10:00'));
        $this->enable(self::MOZ_HOST, ['quota' => 2, 'quota_period' => 'month']);
        $this->fakeOk();

        $metrics = app(DomainMetrics::class);
        $metrics->lookup(['one.test', 'two.test']);
        $third = $metrics->lookup(['three.test'])['three.test'];

        $this->assertNull($third->moz_da);
        $this->assertStringContainsString('free limit', $third->errors['rapidapi']);
        Http::assertSentCount(2);
        $this->assertSame('Limit used, starts again 01 Feb', $this->provider(self::MOZ_HOST)->statusLabel());

        $this->travelTo(Carbon::parse('2027-02-01 00:05'));
        $again = app(DomainMetrics::class)->lookup(['three.test'])['three.test'];

        $this->assertSame(45, $again->moz_da);
        $this->assertSame(1, $this->provider(self::MOZ_HOST)->used);
    }

    public function test_a_quota_answer_from_rapidapi_pauses_the_source_and_another_one_is_used(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 10:00'));
        $full = $this->enable(self::MOZ_HOST);
        $this->enable(self::MOZ8_HOST);
        Http::fake([
            self::MOZ_HOST.'/*' => Http::response(['message' => 'You have exceeded the MONTHLY quota for Requests on your current plan, BASIC.'], 429),
            self::MOZ8_HOST.'/*' => Http::response(['data' => ['mozDA' => '50', 'mozPA' => 41, 'mozSpam' => 1]]),
        ]);

        $result = app(RapidApiPool::class)->ask($full, 'x.test');
        $this->assertStringContainsString('free limit used up', $result['error']);
        $this->assertTrue($full->fresh()->paused_until->equalTo(Carbon::parse('2027-02-01 00:00')));

        $m = app(DomainMetrics::class)->lookup(['site.test'])['site.test'];
        $this->assertSame(50, $m->moz_da);
        Http::assertSentCount(2); // the paused source is not asked again
    }

    public function test_a_source_without_a_subscription_waits_an_hour(): void
    {
        $provider = $this->enable(self::MOZ_HOST);
        Http::fake([self::MOZ_HOST.'/*' => Http::response(['message' => 'You are not subscribed to this API.'], 403)]);

        $m = app(DomainMetrics::class)->lookup(['site.test'])['site.test'];

        $this->assertStringContainsString('not subscribed', $m->errors['rapidapi']);
        $this->assertTrue($provider->fresh()->isPaused());
        $this->assertStringNotContainsString('rapid-key', json_encode($m->errors));
    }

    public function test_the_official_moz_key_comes_first(): void
    {
        AppSetting::put('seo.moz_token', 'moz-token');
        $this->enable(self::MOZ_HOST);
        Http::fake([
            'lsapi.seomoz.com/*' => Http::response(['results' => [['domain_authority' => 70, 'page_authority' => 60, 'spam_score' => 1]]]),
            self::MOZ_HOST.'/*' => Http::response(['domain_authority' => 45]),
        ]);

        $m = app(DomainMetrics::class)->lookup(['site.test'])['site.test'];

        $this->assertSame(70, $m->moz_da);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), self::MOZ_HOST));
    }

    public function test_scores_are_found_in_different_answer_shapes(): void
    {
        $all = ['da', 'pa', 'spam', 'dr'];
        $this->assertSame(['da' => 25, 'pa' => 30, 'spam' => 1, 'dr' => 61.5],
            RapidApiPool::extract(['data' => ['mozDA' => '25', 'mozPA' => 30, 'mozSpam' => 1, 'ahrefsDR' => '61.5']], $all));
        $this->assertSame(['dr' => 50.0],
            RapidApiPool::extract(['domain_rating' => ['domain_rating' => 50, 'ahrefs_rank' => 9000]], ['dr']));
        $this->assertSame(['da' => 12],
            RapidApiPool::extract(['results' => [['Domain Authority' => 12, 'spam_score' => -1]]], ['da', 'spam']));
        $this->assertSame([], RapidApiPool::extract(['da' => 'n/a', 'dr' => 420], ['da', 'dr']));
    }

    public function test_the_admin_manages_the_sources(): void
    {
        $admin = Admin::factory()->create();
        $provider = $this->provider(self::MOZ_HOST);
        $this->fakeOk();

        $this->actingAs($admin, 'admin')->get(route('admin.beta-features.index'))->assertOk()
            ->assertSee('RapidAPI sources')
            ->assertSee('Check DA PA - Moz Metrics')
            ->assertSee('https://rapidapi.com/seodataset/api/ahrefs-domain-research', false)
            ->assertDontSee('rapid-key');

        $this->actingAs($admin, 'admin')->patch(route('admin.beta-features.rapidapi.update', $provider), ['toggle' => 1, 'enabled' => 1])
            ->assertSessionHas('success');
        $this->assertTrue($provider->fresh()->enabled);

        $this->actingAs($admin, 'admin')->patch(route('admin.beta-features.rapidapi.update', $provider), ['quota' => 300, 'quota_period' => 'month']);
        $this->assertSame(300, $provider->fresh()->quota);

        $this->actingAs($admin, 'admin')->post(route('admin.beta-features.rapidapi.test', $provider))
            ->assertSessionHas('success', fn (string $m) => str_contains($m, 'DA 45') && str_contains($m, 'Spam 2'));

        $this->actingAs($admin, 'admin')->patch(route('admin.beta-features.rapidapi.update', $provider), ['toggle' => 1]);
        $this->assertFalse($provider->fresh()->enabled);

        // Another API; the key may only go to rapidapi.com hosts.
        $new = ['name' => 'My DA API', 'host' => 'my-da.p.rapidapi.com', 'method' => 'GET', 'path' => '/check', 'query_param' => 'domain', 'metrics' => ['da', 'pa'], 'quota' => 100, 'quota_period' => 'month'];
        $this->actingAs($admin, 'admin')->post(route('admin.beta-features.rapidapi.store'), ['host' => 'evil.example.com'] + $new)->assertSessionHasErrors('host');
        $this->actingAs($admin, 'admin')->post(route('admin.beta-features.rapidapi.store'), ['query_param' => null] + $new)->assertSessionHasErrors('query_param');
        $this->actingAs($admin, 'admin')->post(route('admin.beta-features.rapidapi.store'), $new)->assertSessionHas('success');
        $added = SeoApiProvider::query()->where('host', 'my-da.p.rapidapi.com')->firstOrFail();
        $this->assertFalse($added->enabled);
        $this->assertSame(['da', 'pa'], $added->metrics);

        $this->actingAs($admin, 'admin')->delete(route('admin.beta-features.rapidapi.destroy', $added));
        $this->assertModelMissing($added);
    }

    public function test_the_admin_sees_the_api_list_with_links(): void
    {
        $admin = Admin::factory()->create();
        $this->enable(self::DR_HOST);

        $this->actingAs($admin, 'admin')->get(route('admin.beta-features.api-list'))->assertOk()
            ->assertSee('SEO API list')
            ->assertSee('Domain Metrics Check')
            ->assertSee('Bulk Moz Da PA Checker (Krishna)')
            ->assertSee('https://rapidapi.com/seodataset/api/ahrefs-domain-research/pricing', false)
            ->assertSee('https://keywordseverywhere.com/account/openpagerank', false)
            ->assertSee('In the checker · On')
            ->assertSee('In the checker · Off')
            ->assertSee('Not added');

        $this->actingAs($admin, 'admin')->get(route('admin.beta-features.index'))
            ->assertSee(route('admin.beta-features.api-list'), false);
    }
}
