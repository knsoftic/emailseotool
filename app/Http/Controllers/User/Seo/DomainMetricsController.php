<?php

namespace App\Http\Controllers\User\Seo;

use App\Http\Controllers\Controller;
use App\Models\DomainMetricCheck;
use App\Services\Seo\DomainMetrics;
use App\Support\Features;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Domain authority checker (beta feature): DA/PA/spam score, DR and Open
 * PageRank of up to 10 websites at a time.
 */
class DomainMetricsController extends Controller
{
    public function __construct(private readonly DomainMetrics $metrics) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('user.seo.domain-metrics', [
            'user' => $user,
            'checks' => DomainMetricCheck::query()->with('metric')->where('user_id', $user->id)
                ->latest('id')->paginate(25),
            'sources' => $this->metrics->sources(),
            'usedToday' => $this->usedToday($request),
            'dailyLimit' => $this->metrics->dailyLimit(),
            'max' => DomainMetrics::MAX_PER_CHECK,
            'isPublic' => Features::isPublic(Features::DOMAIN_METRICS),
            'highlight' => (array) $request->session()->get('checked', []),
        ]);
    }

    public function check(Request $request): RedirectResponse
    {
        $request->validate(['domains' => ['required', 'string', 'max:3000']]);

        if (! $this->metrics->hasSource()) {
            throw ValidationException::withMessages(['domains' => 'The checker is not connected to any score source yet. Your administrator adds the API keys.']);
        }

        $domains = [];
        $invalid = [];
        foreach (preg_split('/[\s,;]+/u', (string) $request->input('domains'), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $item) {
            $domain = DomainMetrics::normalize($item);
            $domain === null ? $invalid[] = mb_strimwidth($item, 0, 40, '…') : $domains[$domain] = true;
        }
        $domains = array_keys($domains);

        if ($invalid !== []) {
            throw ValidationException::withMessages(['domains' => 'Not a website address: '.implode(', ', array_slice($invalid, 0, 5)).'. Write a domain like example.com.']);
        }
        if (count($domains) > DomainMetrics::MAX_PER_CHECK) {
            throw ValidationException::withMessages(['domains' => 'Up to '.DomainMetrics::MAX_PER_CHECK.' websites at a time.']);
        }
        $left = $this->metrics->dailyLimit() - $this->usedToday($request);
        if (count($domains) > $left) {
            throw ValidationException::withMessages(['domains' => $left > 0
                ? "You can check {$left} more ".($left === 1 ? 'website' : 'websites').' today.'
                : 'You have used today\'s '.$this->metrics->dailyLimit().' checks. Try again tomorrow.']);
        }

        $results = $this->metrics->lookup($domains);
        foreach ($results as $metric) {
            DomainMetricCheck::query()->create(['user_id' => $request->user()->id, 'domain_metric_id' => $metric->id]);
        }

        $failed = collect($results)->filter(fn ($m) => ! empty($m->errors))->count();

        return redirect()->route('seo.domain-metrics.index')
            ->with('checked', array_keys($results))
            ->with($failed > 0 ? 'warning' : 'success', $failed > 0
                ? 'Checked, but some scores could not be fetched: see the notes in the table.'
                : 'Checked '.count($results).' '.(count($results) === 1 ? 'website' : 'websites').'.');
    }

    private function usedToday(Request $request): int
    {
        return DomainMetricCheck::query()->where('user_id', $request->user()->id)
            ->where('created_at', '>=', now()->startOfDay())->count();
    }
}
