<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\SeoApiProvider;
use App\Models\User;
use App\Services\Seo\DomainMetrics;
use App\Services\Seo\RapidApiPool;
use App\Support\Features;
use App\Support\SeoApiCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Beta Features: which users are beta testers, which features are still in
 * beta (only testers see them) or public (everyone), and the API keys the
 * domain authority checker uses.
 */
class BetaFeatureController extends Controller
{
    public function index(DomainMetrics $metrics): View
    {
        $testers = User::query()->where('is_beta_tester', true)->orderBy('name')->get();
        $providers = SeoApiProvider::query()->orderBy('id')->get()->each(fn (SeoApiProvider $p) => $p->refreshPeriod());
        // Free requests a month from the switched-on RapidAPI sources, for DA and for DR.
        $monthly = fn (string $metric) => $providers
            ->filter(fn (SeoApiProvider $p) => $p->enabled && in_array($metric, (array) $p->metrics, true))
            ->sum(fn (SeoApiProvider $p) => $p->quota_period === 'day' ? $p->quota * 30 : $p->quota);

        return view('admin.beta-features.index', [
            'features' => collect(Features::ALL)->map(fn (array $f, string $key) => $f + ['key' => $key, 'public' => Features::isPublic($key)]),
            'testers' => $testers,
            'candidates' => User::query()->where('is_beta_tester', false)->orderBy('name')->get(['id', 'name', 'email']),
            'settings' => collect(DomainMetrics::SETTINGS)->map(fn (string $label, string $key) => [
                'label' => $label,
                'saved' => AppSetting::get($key) !== null,
            ]),
            'sources' => $metrics->sources(),
            'dailyLimit' => $metrics->dailyLimit(),
            'providers' => $providers,
            'monthly' => ['da' => $monthly('da'), 'dr' => $monthly('dr')],
            'rapidKey' => AppSetting::get(RapidApiPool::KEY_SETTING) !== null,
        ]);
    }

    /** All the score APIs found, with buttons to their pages and pricing. */
    public function apiList(): View
    {
        return view('admin.beta-features.api-list', [
            'groups' => collect(SeoApiCatalog::APIS)->groupBy(0),
            'providers' => SeoApiProvider::query()->get()->keyBy('link'),
            'oprSaved' => AppSetting::get('seo.opr_key') !== null,
        ]);
    }

    /** Make a feature public (everyone) or put it back in beta (testers only). */
    public function update(Request $request, string $feature): RedirectResponse
    {
        abort_unless(Features::exists($feature), 404);
        $public = $request->boolean('public');
        Features::setPublic($feature, $public);
        $name = Features::ALL[$feature]['name'];

        return back()->with('success', $public
            ? "{$name} is now public: every user sees it."
            : "{$name} is back in beta: only beta testers see it.");
    }

    public function addTester(Request $request): RedirectResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer', Rule::exists('users', 'id')]]);
        $user = User::query()->findOrFail($data['user_id']);
        $user->forceFill(['is_beta_tester' => true])->save();

        return back()->with('success', "{$user->name} is now a beta tester and sees the beta features.");
    }

    public function removeTester(User $user): RedirectResponse
    {
        $user->forceFill(['is_beta_tester' => false])->save();

        return back()->with('success', "{$user->name} is no longer a beta tester.");
    }

    /** API keys: a filled field replaces the saved key, a ticked "Remove" deletes it, empty keeps it. */
    public function saveKeys(Request $request): RedirectResponse
    {
        $rules = ['daily_limit' => ['required', 'integer', 'min:1', 'max:10000'], 'remove' => ['array']];
        foreach (array_keys(DomainMetrics::SETTINGS) as $key) {
            $rules[self::field($key)] = ['nullable', 'string', 'max:500'];
        }
        $data = $request->validate($rules);

        $changed = false;
        foreach (array_keys(DomainMetrics::SETTINGS) as $key) {
            $value = trim((string) ($data[self::field($key)] ?? ''));
            if (in_array(self::field($key), (array) ($data['remove'] ?? []), true)) {
                AppSetting::put($key, null);
                $changed = true;
            } elseif ($value !== '') {
                AppSetting::put($key, $value);
                $changed = true;
            }
        }
        if ($changed) {
            AppSetting::put('seo.keys_changed_at', (string) now()->getTimestamp());
        }
        AppSetting::put('seo.daily_limit', (string) $data['daily_limit']);

        return redirect()->to(route('admin.beta-features.index').'#seo-keys')->with('success', 'Domain authority checker settings saved.');
    }

    /** Checks one well-known domain with the saved keys (uses one credit per source). */
    public function testKeys(DomainMetrics $metrics): RedirectResponse
    {
        if (! $metrics->hasSource()) {
            return redirect()->to(route('admin.beta-features.index').'#seo-keys')->with('error', 'Add at least one API key first.');
        }

        $m = $metrics->lookup(['moz.com'], fresh: true)['moz.com'];
        $parts = array_filter([
            $m->moz_da !== null ? "Moz DA {$m->moz_da}" : null,
            $m->ahrefs_dr !== null ? "Ahrefs DR {$m->ahrefs_dr}" : null,
            $m->opr_score !== null ? "Open PageRank {$m->opr_score}" : null,
        ]);
        $errors = array_values((array) $m->errors);

        return redirect()->to(route('admin.beta-features.index').'#seo-keys')->with($errors === [] ? 'success' : 'warning',
            'Test with moz.com: '.($parts !== [] ? implode(', ', $parts) : 'no scores').'.'.($errors !== [] ? ' Problems: '.implode(' ', $errors) : ''));
    }

    public static function field(string $key): string
    {
        return str_replace('.', '_', $key);
    }
}
