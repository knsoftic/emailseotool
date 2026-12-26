<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Services\Mail\MailQueue;
use App\Services\Mail\MailServerException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/**
 * Admin > Email Queue: the emails still waiting to go out, the state of port 25
 * and the sending speed.
 */
class MailQueueController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(private readonly MailQueue $queue) {}

    public function index(Request $request): View
    {
        return view('admin.mail-queue.index', $this->figures($request) + [
            'wantedSpeed' => $this->queue->wantedSpeed(),
            'maxPerMinute' => $this->queue->maxPerMinute(),
        ]);
    }

    /** Only the figures and the list: the page asks for them every half minute. */
    public function live(Request $request): View
    {
        return view('admin.mail-queue._live', $this->figures($request));
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'per_minute' => ['required', 'integer', 'min:1', 'max:'.$this->queue->maxPerMinute()],
        ]);

        try {
            $this->queue->setSpeed((int) $data['per_minute']);
        } catch (MailServerException $e) {
            report($e);

            return back()->with('error', "The speed was not saved: {$e->getMessage()}");
        }

        return redirect()->route('admin.mail-queue.index')
            ->with('success', "Speed saved: at most {$data['per_minute']} a minute. The server uses it within a minute.");
    }

    /** @return array<string, mixed> */
    private function figures(Request $request): array
    {
        $byDomain = $this->queue->byDomain();
        $domain = $request->query('domain');
        $domain = is_string($domain) && isset($byDomain['domains'][$domain]) ? $domain : null;

        $messages = $this->queue->messages($domain);
        $page = max(1, $request->integer('page', 1));
        $shown = $messages->forPage($page, self::PER_PAGE)->values();

        return [
            'status' => $this->queue->status(),
            'stale' => $this->queue->isStale(),
            'speedPending' => $this->queue->speedIsPending(),
            'minutesLeft' => $this->queue->minutesLeft(),
            'byDomain' => $byDomain,
            'domain' => $domain,
            'messages' => new LengthAwarePaginator($shown, $messages->count(), self::PER_PAGE, $page, [
                'path' => route('admin.mail-queue.index'),
                'query' => array_filter(['domain' => $domain]),
            ]),
            'subjects' => EmailLog::query()->where('direction', EmailLog::DIRECTION_OUT)
                ->whereIn('queue_id', $shown->pluck('id'))->pluck('subject', 'queue_id'),
        ];
    }
}
