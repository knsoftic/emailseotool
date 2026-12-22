<?php

namespace App\Http\Controllers\User\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Niche;
use App\Models\User;
use App\Services\Marketing\ContactData;
use App\Support\Activity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Email marketing: the websites a user reaches out to (guest posts).
 * Users see and change only their own contacts; others return 404.
 */
class ContactController extends Controller
{
    private const SORTS = [
        'newest' => ['created_at', 'desc'],
        'domain' => ['domain', 'asc'],
        'price_asc' => ['price', 'asc'],
        'price_desc' => ['price', 'desc'],
        'da_desc' => ['da', 'desc'],
        'dr_desc' => ['dr', 'desc'],
        'traffic_desc' => ['traffic', 'desc'],
    ];

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $this->filters($request);

        $contacts = $this->filtered($user->contacts(), $filters)
            ->when($filters['status'], fn (Builder $q, string $status) => $q->where('status', $status))
            ->orderByRaw(self::SORTS[$filters['sort']][0].' is null') // empty values last
            ->orderBy(...self::SORTS[$filters['sort']])
            ->orderBy('id', 'desc')
            ->paginate(25)
            ->withQueryString();

        // Counts per status for the chips, with every other filter applied.
        $counts = $this->filtered($user->contacts(), $filters)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('user.marketing.contacts.index', [
            'contacts' => $contacts,
            'filters' => $filters,
            'counts' => $counts,
            'total' => $user->contacts()->count(),
            'niches' => $this->distinct($user, 'niche'),
            'nicheList' => Niche::names(),
            'filtering' => collect($filters)->except(['sort', 'status'])->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('user.marketing.contacts.create', $this->formData($request->user(), new Contact(['status' => 'cold'])));
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $this->validated($request, $user);

        if ($user->contactRoom() === 0) {
            return back()->withInput()->with('error', self::limitMessage($user));
        }

        $contact = $user->contacts()->create($data);
        Activity::record($user, 'contact.created', "Added contact {$contact->domain}");

        if ($request->boolean('add_another')) {
            return redirect()->route('marketing.contacts.create')->with('success', "{$contact->domain} added. Add the next one.");
        }

        return redirect()->route('marketing.contacts.index')->with('success', "{$contact->domain} added to your contacts.");
    }

    /** "You have 100 contacts, the most your plan allows. ..." */
    public static function limitMessage(User $user): string
    {
        return 'You have '.number_format($user->contact_limit).' contacts, the most your plan allows. Delete some you no longer need, or ask the administrator for a bigger plan.';
    }

    public function edit(Request $request, Contact $contact): View
    {
        $this->own($request, $contact);

        return view('user.marketing.contacts.edit', $this->formData($request->user(), $contact));
    }

    public function update(Request $request, Contact $contact): RedirectResponse
    {
        $this->own($request, $contact);

        $contact->update($this->validated($request, $request->user(), $contact));
        Activity::record($request->user(), 'contact.updated', "Edited contact {$contact->domain}");

        return redirect()->to($this->backUrl($request))->with('success', "{$contact->domain} saved.");
    }

    public function destroy(Request $request, Contact $contact): RedirectResponse
    {
        $this->own($request, $contact);

        $contact->delete();
        Activity::record($request->user(), 'contact.deleted', "Deleted contact {$contact->domain}");

        return redirect()->to($this->backUrl($request))->with('success', "{$contact->domain} deleted.");
    }

    /** Several contacts at once: mark hot / warm / cold, or delete. */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in([...Contact::STATUSES, 'delete', 'niche', 'post_type', 'link_type'])],
            // "Set niche / type / link": one of the admin's niches or the known values; empty clears it.
            'niche' => ['nullable', 'string', Rule::in(Niche::names())],
            'post_type' => ['nullable', Rule::in(array_keys(Contact::POST_TYPES))],
            'link_type' => ['nullable', Rule::in(Contact::LINK_TYPES)],
        ], [
            'ids.required' => 'Select at least one contact.',
            'niche.in' => 'Choose one of the niches in the list.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $query = $user->contacts()->whereIn('id', $data['ids']); // never another user's rows
        $count = $query->count();
        $label = $count === 1 ? '1 contact' : "{$count} contacts";
        $domains = (clone $query)->orderBy('domain')->limit(5)->pluck('domain')->implode(', ').($count > 5 ? ', …' : '');

        if ($data['action'] === 'delete') {
            $query->delete();
            $message = "{$label} deleted.";
        } elseif (in_array($data['action'], ['niche', 'post_type', 'link_type'], true)) {
            $field = $data['action'];
            $value = ($data[$field] ?? '') === '' ? null : $data[$field];
            $query->update([$field => $value, 'updated_at' => now()]);
            $shown = match (true) {
                $value === null => null,
                $field === 'post_type' => Contact::POST_TYPES[$value],
                $field === 'link_type' => ucfirst($value),
                default => $value,
            };
            $what = ['niche' => 'niche', 'post_type' => 'type', 'link_type' => 'link'][$field];
            $message = $shown === null ? "{$label}: {$what} cleared." : "{$label}: {$what} set to {$shown}.";
        } else {
            $query->update(['status' => $data['action'], 'updated_at' => now()]);
            $message = "{$label} marked ".ucfirst($data['action']).'.';
        }

        if ($count > 0) {
            Activity::record($user, $data['action'] === 'delete' ? 'contact.deleted' : 'contact.updated', rtrim($message, '.').": {$domains}");
        }

        return redirect()->to($this->backUrl($request))->with('success', $message);
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        $number = fn (string $key, int $max) => is_numeric($request->query($key))
            ? max(0, min($max, (int) $request->query($key))) : null;
        $price = fn (string $key) => is_numeric($request->query($key)) ? max(0, (float) $request->query($key)) : null;

        $sort = (string) $request->query('sort');

        return [
            'search' => mb_substr(trim((string) $request->query('search')), 0, 100),
            'status' => in_array($request->query('status'), Contact::STATUSES, true) ? $request->query('status') : null,
            'post_type' => array_key_exists((string) $request->query('post_type'), Contact::POST_TYPES) ? $request->query('post_type') : null,
            'niche' => mb_substr(trim((string) $request->query('niche')), 0, 80) ?: null,
            'link_type' => in_array($request->query('link_type'), Contact::LINK_TYPES, true) ? $request->query('link_type') : null,
            'price_min' => $price('price_min'),
            'price_max' => $price('price_max'),
            'da_min' => $number('da_min', 100),
            'dr_min' => $number('dr_min', 100),
            'spam_max' => $number('spam_max', 100),
            'has_email' => $request->query('has_email') === '1' ? '1' : null,
            'sort' => array_key_exists($sort, self::SORTS) ? $sort : 'newest',
        ];
    }

    /**
     * Every filter except the status (the status chips count across it).
     *
     * @param  HasMany<Contact, User>  $query
     * @param  array<string, mixed>  $f
     * @return HasMany<Contact, User>
     */
    private function filtered(HasMany $query, array $f): HasMany
    {
        $like = fn (string $value) => '%'.addcslashes($value, '%_\\').'%';

        return $query
            ->when($f['search'], fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('domain', 'like', $like($s))
                ->orWhere('website', 'like', $like($s))
                ->orWhere('site_name', 'like', $like($s))
                ->orWhere('emails', 'like', $like(strtolower($s)))
                ->orWhere('contact_name', 'like', $like($s))
                ->orWhere('notes', 'like', $like($s))
                ->orWhere('extra', 'like', $like($s))))
            ->when($f['post_type'], fn ($q, $v) => $q->where('post_type', $v))
            ->when($f['niche'], fn ($q, $v) => $q->where('niche', $v))
            ->when($f['link_type'], fn ($q, $v) => $q->where('link_type', $v))
            ->when($f['price_min'] !== null, fn ($q) => $q->where('price', '>=', $f['price_min']))
            ->when($f['price_max'] !== null, fn ($q) => $q->where('price', '<=', $f['price_max']))
            ->when($f['da_min'] !== null, fn ($q) => $q->where('da', '>=', $f['da_min']))
            ->when($f['dr_min'] !== null, fn ($q) => $q->where('dr', '>=', $f['dr_min']))
            ->when($f['spam_max'] !== null, fn ($q) => $q->where('spam_score', '<=', $f['spam_max']))
            ->when($f['has_email'], fn ($q) => $q->whereJsonLength('emails', '>', 0));
    }

    /**
     * @return list<string>
     */
    private function distinct(User $user, string $column): array
    {
        return $user->contacts()->whereNotNull($column)->distinct()->orderBy($column)->pluck($column)->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(User $user, Contact $contact): array
    {
        return [
            'contact' => $contact,
            'niches' => Niche::names(),
            // Own field names used before, offered while typing.
            'extraNames' => $user->contacts()->whereNotNull('extra')->pluck('extra')
                ->flatMap(fn ($extra) => array_keys((array) $extra))->unique()->sort()->take(100)->values()->all(),
            'back' => $this->backUrl(request()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, User $user, ?Contact $contact = null): array
    {
        $score = ['nullable', 'integer', 'min:0', 'max:100'];

        $data = $request->validate([
            'website' => ['required', 'string', 'max:255'],
            'site_name' => ['nullable', 'string', 'max:120'],
            'emails' => ['nullable', 'string', 'max:5000'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'niche' => ['nullable', 'string', 'max:80'],
            'post_type' => ['nullable', Rule::in(array_keys(Contact::POST_TYPES))],
            'da' => $score,
            'dr' => $score,
            'spam_score' => $score,
            'performance' => $score,
            'traffic' => ['nullable', 'integer', 'min:0', 'max:4000000000'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'link_type' => ['nullable', Rule::in(Contact::LINK_TYPES)],
            'status' => ['required', Rule::in(Contact::STATUSES)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'extra_names' => ['nullable', 'array', 'max:'.Contact::MAX_EXTRA],
            'extra_names.*' => ['nullable', 'string', 'max:40'],
            'extra_values' => ['nullable', 'array', 'max:'.Contact::MAX_EXTRA],
            'extra_values.*' => ['nullable', 'string', 'max:500'],
        ], [
            'extra_names.max' => 'At most '.Contact::MAX_EXTRA.' own fields per contact.',
            'extra_names.*.max' => 'A field name can be at most 40 characters.',
            'extra_values.*.max' => 'A field value can be at most 500 characters.',
        ], [
            'da' => 'DA', 'dr' => 'DR', 'spam_score' => 'spam score',
        ]);

        $site = ContactData::website($data['website']);
        $emails = ContactData::emails($data['emails'] ?? '');

        // A niche from the admin's list; a contact keeps the one it has even if the admin removed it.
        $niche = ContactData::label($data['niche'] ?? null);
        $listed = Niche::match($niche);
        $keepsOld = $niche !== null && $contact !== null && $niche === $contact->niche;

        // Own fields: name => value; a name used twice is a mistake.
        $extraPairs = [];
        $twice = null;
        foreach (($data['extra_names'] ?? []) as $i => $name) {
            $name = trim((string) $name);
            $value = trim((string) ($data['extra_values'][$i] ?? ''));
            if ($name === '' && $value === '') {
                continue;
            }
            $key = mb_strtolower($name);
            if ($name !== '' && isset($extraPairs[$key])) {
                $twice = $name;
            }
            $extraPairs[$key] = [$name, $value];
        }

        $validator = Validator::make([], []);
        $validator->after(function ($v) use ($site, $emails, $user, $contact, $niche, $listed, $keepsOld, $extraPairs, $twice) {
            foreach ($extraPairs as [$name, $value]) {
                if ($name === '') {
                    $v->errors()->add('extra', "Give the field with \"{$value}\" a name, or remove it.");

                    break;
                }
            }
            if ($twice !== null) {
                $v->errors()->add('extra', "The field \"{$twice}\" is there twice.");
            }

            if ($niche !== null && $listed === null && ! $keepsOld) {
                $v->errors()->add('niche', 'Choose a niche from the list.');
            }

            if ($site === null) {
                $v->errors()->add('website', 'Enter a web address, for example example.com or https://example.com/blog.');

                return;
            }

            $duplicate = $user->contacts()->where('domain', $site['domain'])
                ->when($contact, fn ($q) => $q->whereKeyNot($contact->id))->first();
            if ($duplicate) {
                $v->errors()->add('website', "You already have {$site['domain']} in your contacts.");
            }

            if ($emails['invalid'] !== []) {
                $v->errors()->add('emails', 'Not a valid email: '.implode(', ', array_slice($emails['invalid'], 0, 5)).'.');
            } elseif (count($emails['valid']) > Contact::MAX_EMAILS) {
                $v->errors()->add('emails', 'At most '.Contact::MAX_EMAILS.' emails per website.');
            }
        });
        $validator->validate();

        return [
            ...$site,
            'site_name' => ContactData::label($data['site_name'] ?? null, 120),
            'emails' => $emails['valid'],
            'contact_name' => ContactData::label($data['contact_name'] ?? null, 120),
            'niche' => $listed ?? ($keepsOld ? $niche : null),
            'post_type' => $data['post_type'] ?? null,
            'da' => $data['da'] ?? null,
            'dr' => $data['dr'] ?? null,
            'spam_score' => $data['spam_score'] ?? null,
            'performance' => $data['performance'] ?? null,
            'traffic' => $data['traffic'] ?? null,
            'price' => isset($data['price']) ? number_format((float) $data['price'], 2, '.', '') : null,
            'link_type' => $data['link_type'] ?? null,
            'status' => $data['status'],
            'notes' => isset($data['notes']) ? trim($data['notes']) : null,
            'extra' => Contact::cleanExtra(collect($extraPairs)->mapWithKeys(fn ($pair) => [$pair[0] => $pair[1]])->all()),
        ];
    }

    private function own(Request $request, Contact $contact): void
    {
        abort_unless($contact->user_id === $request->user()->id, 404);
    }

    /** Back to the filtered list the user came from (only our own contacts list). */
    private function backUrl(Request $request): string
    {
        $back = (string) $request->input('back', $request->query('back', ''));
        $list = route('marketing.contacts.index');
        $campaigns = route('marketing.campaigns.index');

        // Back to the contact list, or to the campaign report the contact was opened from.
        return $back === $list || str_starts_with($back, $list.'?') || str_starts_with($back, $campaigns.'/') ? $back : $list;
    }
}
