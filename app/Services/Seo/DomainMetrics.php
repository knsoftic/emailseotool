<?php

namespace App\Services\Seo;

use App\Models\AppSetting;
use App\Models\DomainMetric;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * SEO scores of websites from the APIs the admin added keys for
 * (Admin > Beta Features):
 * - Moz Links API: Domain Authority, Page Authority, Spam Score
 *   (Access ID + Secret Key, or a Moz API token);
 * - Ahrefs API v3: Domain Rating (paid Ahrefs plans);
 * - Open PageRank: a free 0–10 score and a world rank (free key);
 * - RapidAPI sources (RapidApiPool): DA, PA, Spam and DR when the Moz or
 *   Ahrefs key above is not set, taking turns between the switched-on ones.
 * DA and DR are those companies' own scores from their link data, so they
 * can only come from their APIs. Results are kept for a week and shared by
 * all users, so one domain is not paid for twice.
 */
class DomainMetrics
{
    public const KEEP_DAYS = 7;

    public const MAX_PER_CHECK = 10;

    public const DEFAULT_DAILY_LIMIT = 50;

    private const TIMEOUT = 20;

    public function __construct(private RapidApiPool $pool = new RapidApiPool) {}

    /** Settings (AppSetting keys) => label, shown in Admin > Beta Features. */
    public const SETTINGS = [
        'seo.moz_access_id' => 'Moz Access ID',
        'seo.moz_secret_key' => 'Moz Secret Key',
        'seo.moz_token' => 'Moz API token',
        'seo.ahrefs_key' => 'Ahrefs API key',
        'seo.opr_key' => 'Open PageRank API key',
        RapidApiPool::KEY_SETTING => 'RapidAPI key',
    ];

    /**
     * Which sources have keys.
     *
     * @return array{moz: bool, ahrefs: bool, opr: bool}
     */
    public function sources(): array
    {
        return [
            'moz' => $this->mozAuth() !== null || $this->pool->offers(['da', 'pa', 'spam']),
            'ahrefs' => AppSetting::get('seo.ahrefs_key') !== null || $this->pool->offers(['dr']),
            'opr' => AppSetting::get('seo.opr_key') !== null,
        ];
    }

    public function hasSource(): bool
    {
        return in_array(true, $this->sources(), true);
    }

    public function dailyLimit(): int
    {
        return max(1, (int) (AppSetting::get('seo.daily_limit') ?? self::DEFAULT_DAILY_LIMIT));
    }

    /**
     * "https://www.Example.com/page?x" => "example.com"; null when it is not a domain.
     */
    public static function normalize(string $input): ?string
    {
        $host = trim(mb_strtolower($input));
        $host = preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $host) ?? '';
        $host = preg_replace('#[/?\#].*$#', '', $host) ?? '';
        $host = preg_replace('#^[^@]*@#', '', $host) ?? '';
        $host = preg_replace('#:\d+$#', '', $host) ?? '';
        $host = rtrim($host, '.');
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }
        if ($host !== '' && preg_match('/[^\x00-\x7f]/', $host) && function_exists('idn_to_ascii')) {
            $host = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: '';
        }

        $label = '(?!-)[a-z0-9-]{1,63}(?<!-)';
        if (strlen($host) > 253 || ! preg_match('/^(?:'.$label.'\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{1,59})$/', $host)) {
            return null;
        }

        return $host;
    }

    /**
     * Scores for these (normalized) domains: kept ones when not older than a
     * week, the rest asked from the APIs now.
     *
     * @param  list<string>  $domains
     * @return array<string, DomainMetric> by domain
     */
    public function lookup(array $domains, bool $fresh = false): array
    {
        $domains = array_values(array_unique($domains));
        $kept = DomainMetric::query()->whereIn('domain', $domains)->get()->keyBy('domain');
        // Scores from before the admin changed the keys may miss a source.
        $keysChanged = AppSetting::get('seo.keys_changed_at');
        $notBefore = max(now()->subDays(self::KEEP_DAYS)->getTimestamp(), $keysChanged !== null ? (int) $keysChanged : 0);

        $ask = array_values(array_filter($domains, fn (string $d) => $fresh
            || ! isset($kept[$d])
            || $kept[$d]->checked_at === null
            || $kept[$d]->checked_at->getTimestamp() < $notBefore
            || ! empty($kept[$d]->errors)));

        if ($ask !== []) {
            $results = array_fill_keys($ask, ['errors' => []]);
            $this->fromMoz($ask, $results);
            $this->fromAhrefs($ask, $results);
            $this->fromRapidApi($ask, $results);
            $this->fromOpenPageRank($ask, $results);

            foreach ($results as $domain => $values) {
                $values['errors'] = $values['errors'] === [] ? null : $values['errors'];
                $kept[$domain] = DomainMetric::query()->updateOrCreate(['domain' => $domain], $values + [
                    'moz_da' => null, 'moz_pa' => null, 'moz_spam_score' => null,
                    'ahrefs_dr' => null, 'opr_score' => null, 'opr_rank' => null,
                    'checked_at' => now(),
                ]);
            }
        }

        $out = [];
        foreach ($domains as $domain) {
            $out[$domain] = $kept[$domain];
        }

        return $out;
    }

    // ---------- Moz ----------

    /** @return array{type: string, id?: string, secret?: string, token?: string}|null */
    private function mozAuth(): ?array
    {
        $id = AppSetting::get('seo.moz_access_id');
        $secret = AppSetting::get('seo.moz_secret_key');
        if ($id !== null && $secret !== null) {
            return ['type' => 'basic', 'id' => $id, 'secret' => $secret];
        }
        $token = AppSetting::get('seo.moz_token');

        return $token !== null ? ['type' => 'token', 'token' => $token] : null;
    }

    /**
     * Moz Links API v2 url_metrics, up to 50 domains per call.
     *
     * @param  list<string>  $domains
     * @param  array<string, array<string, mixed>>  $results
     */
    private function fromMoz(array $domains, array &$results): void
    {
        $auth = $this->mozAuth();
        if ($auth === null) {
            return;
        }

        foreach (array_chunk($domains, 50) as $chunk) {
            $request = Http::timeout(self::TIMEOUT)->acceptJson();
            $request = $auth['type'] === 'basic'
                ? $request->withBasicAuth($auth['id'], $auth['secret'])
                : $request->withHeaders(['x-moz-token' => $auth['token']]);

            $this->call('Moz', $chunk, $results, fn () => $request->post('https://lsapi.seomoz.com/v2/url_metrics', ['targets' => $chunk]),
                function (array $json) use ($chunk, &$results) {
                    foreach (array_values($json['results'] ?? []) as $i => $row) {
                        $domain = $chunk[$i] ?? null;
                        if ($domain === null || ! is_array($row)) {
                            continue;
                        }
                        $results[$domain]['moz_da'] = self::int($row['domain_authority'] ?? null, 100);
                        $results[$domain]['moz_pa'] = self::int($row['page_authority'] ?? null, 100);
                        $results[$domain]['moz_spam_score'] = isset($row['spam_score']) && $row['spam_score'] >= 0 ? self::int($row['spam_score'], 100) : null;
                    }
                });
        }
    }

    // ---------- Ahrefs ----------

    /**
     * Ahrefs API v3 site-explorer/domain-rating, one domain per call.
     *
     * @param  list<string>  $domains
     * @param  array<string, array<string, mixed>>  $results
     */
    private function fromAhrefs(array $domains, array &$results): void
    {
        $key = AppSetting::get('seo.ahrefs_key');
        if ($key === null) {
            return;
        }

        foreach ($domains as $domain) {
            $this->call('Ahrefs', [$domain], $results,
                fn () => Http::timeout(self::TIMEOUT)->acceptJson()->withToken($key)
                    ->get('https://api.ahrefs.com/v3/site-explorer/domain-rating', ['target' => $domain, 'date' => now()->toDateString()]),
                function (array $json) use ($domain, &$results) {
                    $dr = $json['domain_rating']['domain_rating'] ?? null;
                    $results[$domain]['ahrefs_dr'] = is_numeric($dr) ? round(max(0, min(100, (float) $dr)), 1) : null;
                });
        }
    }

    // ---------- RapidAPI ----------

    /**
     * DA, PA, Spam (when no Moz key) and DR (when no Ahrefs key) from the
     * RapidAPI sources, one domain per request.
     *
     * @param  list<string>  $domains
     * @param  array<string, array<string, mixed>>  $results
     */
    private function fromRapidApi(array $domains, array &$results): void
    {
        $need = array_merge(
            $this->mozAuth() === null ? ['da', 'pa', 'spam'] : [],
            AppSetting::get('seo.ahrefs_key') === null ? ['dr'] : [],
        );
        if ($need === [] || ! $this->pool->offers($need)) {
            return;
        }

        $columns = ['da' => 'moz_da', 'pa' => 'moz_pa', 'spam' => 'moz_spam_score', 'dr' => 'ahrefs_dr'];
        foreach ($domains as $domain) {
            $found = $this->pool->fetch($domain, $need);
            foreach ($found['values'] as $metric => $value) {
                $results[$domain][$columns[$metric]] = $value;
            }
            if ($found['error'] !== null) {
                $results[$domain]['errors']['rapidapi'] = $found['error'];
            }
        }
    }

    // ---------- Open PageRank ----------

    /**
     * Open PageRank getPageRank, up to 100 domains per call.
     *
     * @param  list<string>  $domains
     * @param  array<string, array<string, mixed>>  $results
     */
    private function fromOpenPageRank(array $domains, array &$results): void
    {
        $key = AppSetting::get('seo.opr_key');
        if ($key === null) {
            return;
        }

        foreach (array_chunk($domains, 100) as $chunk) {
            $query = implode('&', array_map(fn (string $d) => 'domains%5B%5D='.rawurlencode($d), $chunk));
            $this->call('Open PageRank', $chunk, $results,
                fn () => Http::timeout(self::TIMEOUT)->acceptJson()->withHeaders(['API-OPR' => $key])
                    ->get('https://openpagerank.com/api/v1.0/getPageRank?'.$query),
                function (array $json) use (&$results) {
                    foreach ($json['response'] ?? [] as $row) {
                        $domain = is_array($row) ? strtolower((string) ($row['domain'] ?? '')) : '';
                        if (! isset($results[$domain])) {
                            continue;
                        }
                        if ((int) ($row['status_code'] ?? 200) !== 200) {
                            continue; // not in their data: no score
                        }
                        $score = $row['page_rank_decimal'] ?? null;
                        $results[$domain]['opr_score'] = is_numeric($score) ? round(max(0, min(10, (float) $score)), 2) : null;
                        $rank = $row['rank'] ?? null;
                        $results[$domain]['opr_rank'] = is_numeric($rank) && (int) $rank > 0 ? (int) $rank : null;
                    }
                });
        }
    }

    // ---------- Shared ----------

    /**
     * One API call; a failure is written to each domain's errors (without keys or raw bodies).
     *
     * @param  list<string>  $domains
     * @param  array<string, array<string, mixed>>  $results
     * @param  callable(): Response  $send
     * @param  callable(array<string, mixed>): void  $read
     */
    private function call(string $source, array $domains, array &$results, callable $send, callable $read): void
    {
        $code = ['Moz' => 'moz', 'Ahrefs' => 'ahrefs', 'Open PageRank' => 'opr'][$source];

        try {
            $response = $send();
        } catch (Throwable) {
            $error = "{$source} did not answer.";
        }

        if (isset($response)) {
            $json = $response->json();
            if ($response->successful() && is_array($json)) {
                $read($json);

                return;
            }
            $error = match (true) {
                in_array($response->status(), [401, 403], true) => "{$source} refused the API key.",
                $response->status() === 402 => "{$source}: no API credits left on the plan.",
                $response->status() === 429 => "{$source}: too many requests, try later.",
                default => "{$source} answered with an error ({$response->status()}).",
            };
        }

        foreach ($domains as $domain) {
            $results[$domain]['errors'][$code] = $error;
        }
    }

    private static function int(mixed $value, int $max): ?int
    {
        return is_numeric($value) ? (int) round(max(0, min($max, (float) $value))) : null;
    }
}
