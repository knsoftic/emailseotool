<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SeoApiProvider;
use App\Services\Seo\RapidApiPool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin > Beta Features > RapidAPI sources: switch sources on or off, set
 * each one's free limit, test one, end a pause, add or remove a source.
 */
class RapidApiProviderController extends Controller
{
    /** The on/off switch (toggle=1) or the limit form (quota, quota_period). */
    public function update(Request $request, SeoApiProvider $provider): RedirectResponse
    {
        if ($request->has('toggle')) {
            $on = $request->boolean('enabled');
            $provider->forceFill(['enabled' => $on] + ($on ? ['paused_until' => null, 'last_error' => null] : []))->save();

            return $this->back($on
                ? "{$provider->name} is on: the checker takes turns with it."
                : "{$provider->name} is off.");
        }

        $data = $request->validate([
            'quota' => ['required', 'integer', 'min:1', 'max:10000000'],
            'quota_period' => ['required', Rule::in(array_keys(SeoApiProvider::PERIODS))],
        ]);
        $provider->forceFill($data)->save();

        return $this->back("{$provider->name}: {$provider->quota} requests ".SeoApiProvider::PERIODS[$provider->quota_period].'.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'link' => ['nullable', 'url', 'starts_with:https://rapidapi.com/', 'max:255'],
            'host' => ['required', 'string', 'max:150', 'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+rapidapi\.com$/'],
            'method' => ['required', Rule::in(['GET', 'POST'])],
            'path' => ['required', 'string', 'max:200', 'regex:#^/[A-Za-z0-9/_.{}~-]*$#',
                Rule::unique('seo_api_providers')->where(fn ($q) => $q->where('host', $request->input('host')))],
            'query_param' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_.-]+$/'],
            'body_field' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_.-]+$/'],
            'body_list' => ['boolean'],
            'metrics' => ['required', 'array', 'min:1'],
            'metrics.*' => [Rule::in(array_keys(SeoApiProvider::METRICS))],
            'quota' => ['required', 'integer', 'min:1', 'max:10000000'],
            'quota_period' => ['required', Rule::in(array_keys(SeoApiProvider::PERIODS))],
        ], [
            'host.regex' => 'Use the API\'s rapidapi.com host, for example some-api.p.rapidapi.com.',
            'path.unique' => 'This API is already in the list.',
        ]);

        if (! str_contains($data['path'], '{domain}') && empty($data['query_param']) && empty($data['body_field'])) {
            return back()->withInput()->withErrors(['query_param' => 'Say where the website goes: a query parameter, a body field, or {domain} in the path.']);
        }

        $provider = SeoApiProvider::query()->create([
            ...$data,
            'body_list' => (bool) ($data['body_list'] ?? false),
            'metrics' => array_values(array_intersect(array_keys(SeoApiProvider::METRICS), $data['metrics'])),
            'enabled' => false,
        ]);

        return $this->back("{$provider->name} added. Start its free plan on RapidAPI, then press Test and switch it on.");
    }

    public function destroy(SeoApiProvider $provider): RedirectResponse
    {
        $provider->delete();

        return $this->back("{$provider->name} removed from the list.");
    }

    public function resume(SeoApiProvider $provider): RedirectResponse
    {
        $provider->forceFill(['paused_until' => null, 'last_error' => null])->save();

        return $this->back("{$provider->name} is no longer paused.");
    }

    /** One request with moz.com (counts against its limit). */
    public function test(SeoApiProvider $provider, RapidApiPool $pool): RedirectResponse
    {
        if ($pool->key() === null) {
            return $this->back('Save your RapidAPI key in the API keys card first.', 'error');
        }

        $result = $pool->ask($provider, 'moz.com');
        if ($result['error'] !== null) {
            return $this->back("{$provider->name} with moz.com: {$result['error']}", 'warning');
        }

        $parts = [];
        foreach ($result['values'] as $metric => $value) {
            $parts[] = SeoApiProvider::METRICS[$metric].' '.$value;
        }

        return $this->back("{$provider->name} with moz.com: ".implode(', ', $parts).'. It works.');
    }

    private function back(string $message, string $type = 'success'): RedirectResponse
    {
        return redirect()->to(route('admin.beta-features.index').'#rapidapi')->with($type, $message);
    }
}
