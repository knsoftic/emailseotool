<?php

namespace App\Http\Controllers\User\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\EmailAccount;
use App\Models\Niche;
use App\Models\User;
use App\Services\Marketing\CampaignAudience;
use App\Support\Activity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Email marketing: send a template to the contacts picked with filters, then
 * see who got it, who did not and who replied. Other users' campaigns return 404.
 */
class CampaignController extends Controller
{
    /** Report tabs: tab => statuses shown. */
    public const TABS = [
        'all' => null,
        'replied' => ['replied'],
        'delivered' => ['delivered'],
        'sent' => ['sent'],
        'failed' => ['failed'],
        'pending' => ['pending'],
        'unsubscribed' => ['unsubscribed'],
        'cancelled' => ['cancelled'],
    ];

    public function __construct(private readonly CampaignAudience $audience) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $campaigns = $user->campaigns()->with('emailAccount', 'senders')->latest()->paginate(20);

        $counts = CampaignRecipient::query()
            ->whereIn('campaign_id', $campaigns->pluck('id'))
            ->selectRaw('campaign_id, status, count(*) as total')
            ->groupBy('campaign_id', 'status')
            ->get()
            ->groupBy('campaign_id')
            ->map(fn (Collection $rows) => $rows->pluck('total', 'status')->map(fn ($n) => (int) $n));

        return view('user.marketing.campaigns.index', ['campaigns' => $campaigns, 'counts' => $counts]);
    }

    public function create(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $this->audience->filters($request->query());
        $template = $request->filled('template')
            ? $user->emailTemplates()->whereKey($request->integer('template'))->first()
            : null;
        $accounts = $this->accounts($user);
        $defaults = [];

        // "Copy": the same filters, template, mailboxes and speed as an earlier campaign.
        $copy = $request->filled('copy') ? $user->campaigns()->with('senders')->whereKey($request->integer('copy'))->first() : null;
        if ($copy !== null) {
            $filters = $this->audience->filters((array) $copy->filters);
            $template = $copy->template()->first() ?? $template;
            $senders = $copy->senders->isNotEmpty() ? $copy->senders->modelKeys() : array_filter([$copy->email_account_id]);
            $defaults = [
                'name' => Str::limit($copy->name.' (copy)', 120, ''),
                'send_to' => $copy->send_to,
                'per_hour' => $copy->per_hour,
                'accounts' => array_values(array_intersect($accounts->modelKeys(), $senders)) ?: $accounts->modelKeys(),
            ];
        }

        // Saved filters picked above the filters.
        $saved = $user->savedAudiences()->orderBy('name')->get();
        $chosenAudience = $request->filled('audience') ? $saved->firstWhere('id', $request->integer('audience')) : null;
        if ($chosenAudience !== null) {
            $filters = $this->audience->filters((array) $chosenAudience->filters);
        }

        return view('user.marketing.campaigns.create', [
            'filters' => $filters,
            'defaults' => $defaults,
            'copyOf' => $copy,
            'savedAudiences' => $saved,
            'chosenAudience' => $chosenAudience,
            'templates' => $user->emailTemplates()->orderBy('name')->get(['id', 'name', 'subject']),
            'accounts' => $accounts,
            'niches' => $this->niches($user),
            'chosenTemplate' => $template?->id,
            'matching' => $this->audience->count($user, $filters),
            'contactsTotal' => $user->contacts()->count(),
            'timezone' => $user->settings->timezoneName(),
            'dailyLimit' => (int) $user->daily_send_limit,
        ]);
    }

    /** Live count and the first contacts for the filters in the builder. */
    public function audience(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $this->audience->filters($request->query());
        $count = $this->audience->count($user, $filters);
        $taking = min($count, $filters['limit'] ?? Campaign::MAX_RECIPIENTS, Campaign::MAX_RECIPIENTS);
        $contacts = $this->audience->query($user, $filters)->limit(8)->get();
        $currency = config('marketing.currency_symbol', '$');

        $emails = null;
        if ($taking > 0 && $taking <= Campaign::MAX_RECIPIENTS) {
            $emails = count($this->audience->recipients($user, $this->audience->contacts($user, $filters), $request->query('send_to') === 'all' ? 'all' : 'first'));
        }

        return response()->json([
            'count' => $count,
            'taking' => $taking,
            'emails' => $emails,
            'max' => Campaign::MAX_RECIPIENTS,
            'contacts' => $contacts->map(fn (Contact $c) => [
                'id' => $c->id,
                'name' => $c->displayName(),
                'domain' => $c->domain,
                'email' => collect($c->emails)->first(),
                'more_emails' => max(0, count((array) $c->emails) - 1),
                'niche' => $c->niche,
                'da' => $c->da,
                'dr' => $c->dr,
                'ss' => $c->spam_score,
                'traffic' => $c->traffic,
                'price' => $c->price === null ? null : $currency.rtrim(rtrim((string) $c->price, '0'), '.'),
            ])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        // The mailboxes to send from (email_account_id: one, as forms before sent it).
        $ids = $request->has('email_account_ids')
            ? (array) $request->input('email_account_ids')
            : array_filter([$request->input('email_account_id')]);
        $ids = array_values(array_unique(array_map('intval', array_filter($ids, 'is_numeric'))));
        $request->merge(['email_account_ids' => $ids]);
        $accounts = $user->emailAccounts()->with('domain')->whereIn('id', $ids)->orderBy('email')->get();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email_account_ids' => ['required', 'array', function (string $attribute, mixed $value, \Closure $fail) use ($accounts, $ids) {
                if ($accounts->count() !== count($ids)) {
                    $fail('Choose your own mailboxes to send from.');
                }
            }],
            'email_template_id' => ['required', 'integer', Rule::exists('email_templates', 'id')->where('user_id', $user->id)],
            'send_to' => ['required', Rule::in(['first', 'all'])],
            'per_hour' => ['required', 'integer', Rule::in(Campaign::SPEEDS)],
            'when' => ['required', Rule::in(['now', 'later'])],
            'scheduled_at' => ['nullable', 'required_if:when,later', 'date_format:Y-m-d\TH:i'],
            'confirm_consent' => ['accepted'],
        ], [
            'email_template_id.required' => 'Choose the template to send.',
            'email_template_id.exists' => 'Choose one of your templates.',
            'email_account_ids.required' => 'Choose at least one of your mailboxes to send from.',
            'scheduled_at.required_if' => 'Choose the date and time to start sending.',
            'confirm_consent.accepted' => 'Please confirm that these contacts may be emailed.',
        ]);

        $blocked = $accounts->reject(fn (EmailAccount $a) => $a->canSend());
        if ($blocked->isNotEmpty()) {
            throw ValidationException::withMessages(['email_account_ids' => $blocked->pluck('email')->join(', ', ' and ').' cannot send email right now (disabled, or SMTP access is off).']);
        }
        if ((int) $user->daily_send_limit <= 0) {
            throw ValidationException::withMessages(['email_account_ids' => 'Sending email is turned off for your account. Please ask the administrator.']);
        }

        $scheduledAt = null;
        if ($data['when'] === 'later') {
            $scheduledAt = Carbon::createFromFormat('Y-m-d\TH:i', $data['scheduled_at'], $user->settings->timezoneName())->setTimezone(config('app.timezone'));
            if ($scheduledAt->isPast() || $scheduledAt->gt(now()->addDays(60))) {
                throw ValidationException::withMessages(['scheduled_at' => 'Choose a time in the next 60 days.']);
            }
        }

        $template = $user->emailTemplates()->findOrFail($data['email_template_id']);
        $filters = $this->audience->filters($request->input('filters', []));
        $contacts = $this->audience->contacts($user, $filters);
        $rows = $this->audience->recipients($user, $contacts, $data['send_to']);

        if ($rows === []) {
            throw ValidationException::withMessages(['filters' => 'No contact matches these filters (contacts need an email, and unsubscribed contacts are left out). Change the filters and try again.']);
        }

        $campaign = DB::transaction(function () use ($user, $data, $accounts, $template, $filters, $rows, $scheduledAt) {
            $campaign = $user->campaigns()->create([
                'email_account_id' => $accounts->first()->id,
                'email_template_id' => $template->id,
                'name' => $data['name'],
                'subject' => $template->subject,
                'body' => $template->body,
                'filters' => $filters,
                'send_to' => $data['send_to'],
                'per_hour' => (int) $data['per_hour'],
                'status' => Campaign::STATUS_SCHEDULED,
                'scheduled_at' => $scheduledAt,
                'next_send_at' => $scheduledAt,
            ]);
            $campaign->senders()->attach($accounts->modelKeys());

            $now = now();
            foreach (array_chunk($rows, 200) as $chunk) {
                CampaignRecipient::insert(array_map(fn (array $row) => [
                    'campaign_id' => $campaign->id,
                    'contact_id' => $row['contact']->id,
                    'email' => $row['email'],
                    'domain' => Str::limit((string) $row['contact']->domain, 190, ''),
                    'site_name' => $row['contact']->site_name,
                    'status' => 'pending',
                    'token' => Str::random(40),
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk));
            }

            return $campaign;
        });

        $count = count($rows);
        $emails = $count.' '.Str::plural('email', $count);
        Activity::record($user, 'campaign.created', "Created campaign \"{$campaign->name}\" to {$emails}");

        $message = $scheduledAt !== null
            ? "Campaign saved: {$emails}, sending starts ".$user->localTime($scheduledAt)->format('d M Y, H:i').'.'
            : "Campaign started: {$emails}, about {$campaign->per_hour} an hour. The first ones go out within a minute.";

        return redirect()->route('marketing.campaigns.report', $campaign)->with('success', $message);
    }

    public function report(Request $request, Campaign $campaign): View
    {
        $this->own($request, $campaign);

        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'all';
        $search = mb_substr(trim((string) $request->query('search')), 0, 100);
        $like = '%'.addcslashes($search, '%_\\').'%';

        $recipients = $campaign->recipients()
            ->with('contact:id,status,niche,da,dr,price', 'emailAccount:id,email')
            ->when(self::TABS[$tab] !== null, fn ($q) => $q->whereIn('status', self::TABS[$tab]))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('email', 'like', $like)
                ->orWhere('domain', 'like', $like)->orWhere('site_name', 'like', $like)))
            ->orderByRaw("case status when 'replied' then 0 when 'failed' then 1 when 'delivered' then 2 when 'sent' then 3 when 'pending' then 4 else 5 end")
            ->orderByDesc('replied_at')
            ->orderByDesc('sent_at')
            ->orderBy('id')
            ->paginate(50)
            ->withQueryString();

        $campaign->load('emailAccount', 'senders', 'template');

        return view('user.marketing.campaigns.report', [
            'campaign' => $campaign,
            'counts' => $campaign->counts(),
            'recipients' => $recipients,
            'tab' => $tab,
            'search' => $search,
        ]);
    }

    public function pause(Request $request, Campaign $campaign): RedirectResponse
    {
        $this->own($request, $campaign);

        if (! $campaign->isActive()) {
            return back()->with('error', 'Only a campaign that is sending or waiting to start can be paused.');
        }

        $campaign->update(['status' => Campaign::STATUS_PAUSED, 'notice' => null]);
        Activity::record($request->user(), 'campaign.paused', "Paused campaign \"{$campaign->name}\"");

        return back()->with('success', 'Campaign paused. No more emails go out until you press Resume.');
    }

    public function resume(Request $request, Campaign $campaign): RedirectResponse
    {
        $this->own($request, $campaign);

        if ($campaign->status !== Campaign::STATUS_PAUSED) {
            return back()->with('error', 'Only a paused campaign can be resumed.');
        }

        $campaign->update([
            'status' => $campaign->started_at !== null ? Campaign::STATUS_SENDING : Campaign::STATUS_SCHEDULED,
            'next_send_at' => $campaign->scheduled_at !== null && $campaign->scheduled_at->isFuture() ? $campaign->scheduled_at : null,
            'notice' => null,
        ]);
        Activity::record($request->user(), 'campaign.resumed', "Resumed campaign \"{$campaign->name}\"");

        return back()->with('success', 'Campaign resumed. The next email goes out within a minute.');
    }

    public function cancel(Request $request, Campaign $campaign): RedirectResponse
    {
        $this->own($request, $campaign);

        if ($campaign->isFinished()) {
            return back()->with('error', 'This campaign has already ended.');
        }

        $stopped = DB::transaction(function () use ($campaign) {
            $stopped = $campaign->recipients()->where('status', 'pending')->update(['status' => 'cancelled', 'updated_at' => now()]);
            $campaign->update(['status' => Campaign::STATUS_CANCELLED, 'completed_at' => now(), 'next_send_at' => null, 'notice' => null]);

            return $stopped;
        });
        $emails = $stopped.' '.Str::plural('email', $stopped);
        Activity::record($request->user(), 'campaign.cancelled', "Stopped campaign \"{$campaign->name}\" ({$emails} not sent)");

        return back()->with('success', $stopped === 1
            ? 'Campaign stopped. 1 email that was still waiting will not be sent.'
            : "Campaign stopped. {$emails} that were still waiting will not be sent.");
    }

    /** Another user's campaign does not exist for this user. */
    private function own(Request $request, Campaign $campaign): void
    {
        abort_unless($campaign->user_id === $request->user()->id, 404);
    }

    /** @return Collection<int, EmailAccount> mailboxes that can send */
    private function accounts(User $user): Collection
    {
        return $user->emailAccounts()->with('domain')->orderBy('email')->get()
            ->filter(fn (EmailAccount $a) => $a->canSend())
            ->values();
    }

    /** @return list<string> the admin's niches and any other niche the user's contacts have */
    private function niches(User $user): array
    {
        $names = array_merge(Niche::names(), $user->contacts()->whereNotNull('niche')->distinct()->pluck('niche')->all());
        $names = array_values(array_unique($names));
        natcasesort($names);

        return array_values($names);
    }
}
