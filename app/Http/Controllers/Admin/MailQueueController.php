<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Services\Mail\MailQueue;
use App\Services\Mail\MailServerException;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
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

    /** The "Check now" button: is port 25 open at this moment? */
    public function check(): RedirectResponse
    {
        return $this->ask(MailQueue::CHECK);
    }

    /** The "Restart mail server" button. */
    public function restart(Request $request): RedirectResponse
    {
        Log::info('Restart of the mail server asked for', ['admin_id' => $request->user('admin')->id]);

        return $this->ask(MailQueue::RESTART);
    }

    /** The page itself shows how it goes: it asks for news every two seconds until it is done. */
    private function ask(string $action): RedirectResponse
    {
        $back = redirect()->route('admin.mail-queue.index');

        if (! $this->queue->takesRequests()) {
            return $back->with('error', 'The server part of the queue does not answer. Run deploy/mail-queue-install.sh once as root.');
        }
        if ($this->queue->pending() !== null) {
            return $back->with('error', 'The server is still busy with the last request. Wait some seconds.');
        }
        if (($free = $this->queue->freeAt($action)) > now()->timestamp) {
            $wait = Format::duration(max(60, $free - now()->timestamp));

            return $back->with('error', $action === MailQueue::RESTART
                ? "The mail server was restarted only some minutes ago. Possible again in {$wait}."
                : 'Port 25 was tested less than a minute ago. The answer is on this page.');
        }

        try {
            $this->queue->ask($action);
        } catch (MailServerException $e) {
            report($e);

            return $back->with('error', "The server could not be asked: {$e->getMessage()}");
        }

        return $back;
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
            'server' => $this->queue->takesRequests() ? [
                'running' => $this->queue->isRunning(),
                'pending' => $this->queue->pending(),
                'answer' => $this->queue->answer(),
                'check_from' => $this->queue->freeAt(MailQueue::CHECK),
                'restart_from' => $this->queue->freeAt(MailQueue::RESTART),
            ] : null,
            'speedPending' => $this->queue->speedIsPending(),
            'minutesLeft' => $this->queue->minutesLeft(),
            'nextTries' => $this->queue->nextTries(),
            'triedBefore' => $this->queue->triedBefore(),
            'pace' => $this->queue->pace(),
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
