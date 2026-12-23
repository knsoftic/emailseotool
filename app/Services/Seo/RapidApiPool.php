<?php

namespace App\Services\Seo;

use App\Models\AppSetting;
use App\Models\SeoApiProvider;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * DA, PA, Spam and DR from RapidAPI sources (Admin > Beta Features), one
 * RapidAPI key for all of them. Each domain goes to a source picked at
 * random, weighted by the requests it has left, so the load is shared.
 * A source whose free limit is used up (or that RapidAPI says is over its
 * quota) is skipped until its next day or month, then used again.
 */
class RapidApiPool
{
    public const KEY_SETTING = 'seo.rapidapi_key';

    /** Main scores: a domain is asked from more sources until these are found. */
    private const PRIMARY = ['da', 'dr'];

    private const MAX_TRIES = 3;

    private const TIMEOUT = 20;

    /** Response keys (lowercase, letters and digits only) => metric. */
    private const KEYS = [
        'da' => ['domainauthority', 'mozda', 'da', 'pda', 'mozdomainauthority'],
        'pa' => ['pageauthority', 'mozpa', 'pa', 'upa', 'mozpageauthority'],
        'spam' => ['spamscore', 'mozspam', 'mozspamscore', 'spam'],
        'dr' => ['domainrating', 'ahrefsdr', 'dr', 'ahrefsdomainrating'],
    ];

    /** @var Collection<int, SeoApiProvider>|null */
    private ?Collection $enabled = null;

    public function key(): ?string
    {
        return AppSetting::get(self::KEY_SETTING);
    }

    /** @return Collection<int, SeoApiProvider> */
    public function enabled(): Collection
    {
        return $this->enabled ??= SeoApiProvider::query()->where('enabled', true)->orderBy('id')->get();
    }

    /**
     * Whether a key is saved and a switched-on source gives any of these metrics.
     *
     * @param  list<string>  $metrics
     */
    public function offers(array $metrics): bool
    {
        return $this->key() !== null
            && $this->enabled()->contains(fn (SeoApiProvider $p) => $p->covers($metrics) !== []);
    }

    /** Host names must be RapidAPI's, so the key is never sent anywhere else. */
    public static function validHost(string $host): bool
    {
        return (bool) preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+rapidapi\.com$/', $host);
    }

    /**
     * Scores of one domain for the metrics still missing.
     *
     * @param  list<string>  $need  metric keys (see SeoApiProvider::METRICS)
     * @return array{values: array<string, int|float>, error: ?string}
     */
    public function fetch(string $domain, array $need): array
    {
        $values = [];
        $tried = [];
        $error = null;
        $key = $this->key();
        $primary = array_values(array_intersect($need, self::PRIMARY));

        for ($try = 0; $try < self::MAX_TRIES && $key !== null; $try++) {
            $missing = array_values(array_diff($need, array_keys($values)));
            $missingPrimary = array_values(array_intersect($primary, $missing));
            if ($missingPrimary === [] && ($primary !== [] || $values !== [])) {
                break;
            }
            $wanted = $missingPrimary !== [] ? $missingPrimary : $missing;

            $candidates = $this->enabled()->filter(fn (SeoApiProvider $p) => ! in_array($p->id, $tried, true)
                && $p->covers($wanted) !== [] && $p->isAvailable());
            $provider = $this->pick($candidates, $missing);
            if ($provider === null) {
                break;
            }
            $tried[] = $provider->id;

            $result = $this->ask($provider, $domain, $key);
            if ($result['error'] !== null) {
                $error = "{$provider->name}: {$result['error']}";

                continue;
            }
            $values += array_intersect_key($result['values'], array_flip($missing));
        }

        $stillMissing = array_values(array_diff($primary, array_keys($values)));
        if ($stillMissing !== [] && $this->offers($stillMissing)) {
            $error ??= $key === null
                ? 'RapidAPI: no key saved.'
                : 'RapidAPI: every source for '.implode(' and ', array_map(fn ($m) => SeoApiProvider::METRICS[$m], $stillMissing)).' has used its free limit; they start again by themselves.';
        } else {
            $error = null;
        }

        return ['values' => $values, 'error' => $error];
    }

    /**
     * One request to one source, counted against its limit. Used by fetch()
     * and by the admin's Test button (which also ends a pause when it works).
     *
     * @return array{values: array<string, int|float>, error: ?string}
     */
    public function ask(SeoApiProvider $provider, string $domain, ?string $key = null): array
    {
        $key ??= $this->key();
        if ($key === null) {
            return ['values' => [], 'error' => 'no RapidAPI key saved.'];
        }
        if (! self::validHost($provider->host)) {
            return ['values' => [], 'error' => 'the host is not a rapidapi.com address.'];
        }

        $provider->refreshPeriod();
        $provider->forceFill(['used' => $provider->used + 1, 'last_used_at' => now()])->save();

        try {
            $response = $this->send($provider, $domain, $key);
        } catch (Throwable) {
            return $this->failed($provider, 'did not answer.');
        }

        $json = $response->json();
        if (! $response->successful()) {
            $message = is_array($json) ? (string) ($json['message'] ?? $json['error'] ?? '') : '';

            if ($response->status() === 429 && preg_match('/quota|exceeded|limit/i', $message)) {
                $provider->pauseUntilNextPeriod('Free limit used up on RapidAPI.');

                return ['values' => [], 'error' => 'free limit used up; it starts again '.$provider->paused_until->format('d M').'.'];
            }
            if (in_array($response->status(), [401, 403], true)) {
                $reason = preg_match('/not subscribed/i', $message)
                    ? 'not subscribed: start its plan on RapidAPI.'
                    : 'RapidAPI refused the key.';
                $provider->forceFill(['paused_until' => now()->addHour(), 'last_error' => $reason])->save();

                return ['values' => [], 'error' => $reason];
            }

            return $this->failed($provider, $response->status() === 429
                ? 'too many requests, try later.'
                : "answered with an error ({$response->status()}).");
        }

        $values = is_array($json) ? self::extract($json, (array) $provider->metrics) : [];
        if ($values === []) {
            return $this->failed($provider, 'answered without scores.');
        }

        $provider->forceFill(['last_ok_at' => now(), 'last_error' => null, 'paused_until' => null])->save();

        return ['values' => $values, 'error' => null];
    }

    /**
     * Finds the metrics in any JSON shape: {"domain_authority": 25},
     * {"data": {"mozDA": "25"}}, {"results": [{"dr": 61.5}]}, …
     * Nearest keys win; values must be numbers from 0 to 100.
     *
     * @param  array<mixed>  $json
     * @param  list<string>  $metrics
     * @return array<string, int|float>
     */
    public static function extract(array $json, array $metrics): array
    {
        $found = [];
        $queue = [$json];
        while ($queue !== [] && count($found) < count($metrics)) {
            $next = [];
            foreach ($queue as $node) {
                foreach ($node as $k => $v) {
                    if (is_array($v)) {
                        $next[] = $v;

                        continue;
                    }
                    $name = preg_replace('/[^a-z0-9]/', '', strtolower((string) $k));
                    foreach ($metrics as $metric) {
                        if (isset($found[$metric]) || ! in_array($name, self::KEYS[$metric] ?? [], true)) {
                            continue;
                        }
                        $number = is_string($v) ? trim(str_replace('%', '', $v)) : $v;
                        if (is_numeric($number) && (float) $number >= 0 && (float) $number <= 100) {
                            $found[$metric] = $metric === 'dr' ? round((float) $number, 1) : (int) round((float) $number);
                        }
                    }
                }
            }
            $queue = $next;
        }

        return $found;
    }

    /**
     * Random pick, weighted by requests left times how many missing scores it gives.
     *
     * @param  Collection<int, SeoApiProvider>  $candidates
     * @param  list<string>  $missing
     */
    private function pick(Collection $candidates, array $missing): ?SeoApiProvider
    {
        $weights = $candidates->mapWithKeys(fn (SeoApiProvider $p) => [$p->id => max(1, $p->remaining()) * max(1, count($p->covers($missing)))]);
        $total = $weights->sum();
        if ($total <= 0) {
            return null;
        }
        $roll = random_int(1, $total);
        foreach ($weights as $id => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $candidates->firstWhere('id', $id);
            }
        }

        return $candidates->first();
    }

    private function send(SeoApiProvider $provider, string $domain, string $key): Response
    {
        $url = 'https://'.$provider->host.str_replace('{domain}', rawurlencode($domain), $provider->path);
        $request = Http::timeout(self::TIMEOUT)->acceptJson()->withHeaders([
            'X-RapidAPI-Key' => $key,
            'X-RapidAPI-Host' => $provider->host,
        ]);
        $query = $provider->query_param ? [$provider->query_param => $domain] : [];

        if (strtoupper($provider->method) === 'POST') {
            $body = $provider->body_field ? [$provider->body_field => $provider->body_list ? [$domain] : $domain] : [];

            return $request->post($url.($query !== [] ? '?'.http_build_query($query) : ''), $body);
        }

        return $request->get($url, $query);
    }

    /** @return array{values: array<string, int|float>, error: string} */
    private function failed(SeoApiProvider $provider, string $error): array
    {
        $provider->forceFill(['last_error' => $error])->save();

        return ['values' => [], 'error' => $error];
    }
}
