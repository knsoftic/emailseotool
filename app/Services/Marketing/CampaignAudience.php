<?php

namespace App\Services\Marketing;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;

/**
 * The contacts a campaign goes to: the user's contacts that match the filters,
 * have an email, did not unsubscribe and are not already waiting in another
 * campaign. The same filters are used for the count shown while building the
 * campaign and for the list saved when it is created.
 */
class CampaignAudience
{
    /** Who was emailed before (in this user's campaigns). */
    public const OUTREACH = [
        'not_replied' => 'Everyone who has not replied yet',
        'new' => 'Never emailed before',
        'no_reply' => 'Emailed before, no reply yet (follow-up)',
        'replied' => 'Only contacts who replied',
        'any' => 'Everyone, replied or not',
    ];

    public const PRICE = [
        'any' => 'Any',
        'none' => 'No price yet',
        'has' => 'Has a price',
    ];

    /** Order of the contacts when only some of them are taken. */
    public const ORDERS = [
        'da_desc' => ['da', 'desc', 'Highest DA first'],
        'dr_desc' => ['dr', 'desc', 'Highest DR first'],
        'traffic_desc' => ['traffic', 'desc', 'Most traffic first'],
        'price_asc' => ['price', 'asc', 'Cheapest first'],
        'newest' => ['created_at', 'desc', 'Newest contacts first'],
    ];

    /** Statuses that mean the email went out. */
    public const EMAILED = ['sent', 'delivered', 'replied'];

    /**
     * Clean filter values from the form (anything unknown is ignored).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function filters(array $input): array
    {
        $int = function (string $key, int $max) use ($input): ?int {
            $value = $input[$key] ?? null;

            return is_numeric($value) ? max(0, min($max, (int) $value)) : null;
        };
        $money = function (string $key) use ($input): ?float {
            $value = $input[$key] ?? null;

            return is_numeric($value) ? max(0, min(9_999_999, round((float) $value, 2))) : null;
        };
        $list = function (string $key, ?array $allowed = null) use ($input): array {
            $values = $input[$key] ?? [];
            $values = is_array($values) ? $values : [$values];
            $values = array_values(array_unique(array_filter(array_map(
                fn ($v) => is_scalar($v) ? mb_substr(trim((string) $v), 0, 80) : '',
                $values
            ), fn (string $v) => $v !== '')));

            return array_slice($allowed === null ? $values : array_values(array_intersect($values, $allowed)), 0, 50);
        };
        $one = fn (string $key, array $allowed, ?string $default = null) => in_array($input[$key] ?? null, $allowed, true) ? $input[$key] : $default;

        return [
            'search' => mb_substr(trim((string) (is_scalar($input['search'] ?? null) ? $input['search'] : '')), 0, 100),
            'niches' => $list('niches'),
            'post_types' => $list('post_types', array_keys(Contact::POST_TYPES)),
            'link_type' => $one('link_type', Contact::LINK_TYPES),
            'statuses' => $list('statuses', Contact::STATUSES),
            'price' => $one('price', array_keys(self::PRICE), 'any'),
            'price_min' => $money('price_min'),
            'price_max' => $money('price_max'),
            'traffic_min' => $int('traffic_min', 2_000_000_000),
            'traffic_max' => $int('traffic_max', 2_000_000_000),
            'speed_min' => $int('speed_min', 100),
            'da_min' => $int('da_min', 100),
            'da_max' => $int('da_max', 100),
            'dr_min' => $int('dr_min', 100),
            'dr_max' => $int('dr_max', 100),
            'spam_max' => $int('spam_max', 100),
            'outreach' => $one('outreach', array_keys(self::OUTREACH), 'not_replied'),
            'order' => $one('order', array_keys(self::ORDERS), 'da_desc'),
            'limit' => $int('limit', Campaign::MAX_RECIPIENTS),
        ];
    }

    /**
     * Contacts matching the filters, best first.
     *
     * @param  array<string, mixed>  $f  from filters()
     * @return Builder<Contact>
     */
    public function query(User $user, array $f): Builder
    {
        $like = fn (string $value) => '%'.addcslashes($value, '%_\\').'%';
        [$column, $direction] = self::ORDERS[$f['order']];

        $query = Contact::query()
            ->where('user_id', $user->id)
            ->whereNull('unsubscribed_at')
            ->whereJsonLength('emails', '>', 0)
            ->when($f['search'] !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('domain', 'like', $like($f['search']))
                ->orWhere('site_name', 'like', $like($f['search']))
                ->orWhere('emails', 'like', $like(strtolower($f['search'])))
                ->orWhere('contact_name', 'like', $like($f['search']))
                ->orWhere('notes', 'like', $like($f['search']))))
            ->when($f['niches'] !== [], fn (Builder $q) => $q->whereIn('niche', $f['niches']))
            ->when($f['post_types'] !== [], fn (Builder $q) => $q->whereIn('post_type', $f['post_types']))
            ->when($f['link_type'] !== null, fn (Builder $q) => $q->where('link_type', $f['link_type']))
            ->when($f['statuses'] !== [], fn (Builder $q) => $q->whereIn('status', $f['statuses']))
            ->when($f['price'] === 'none', fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereNull('price')->orWhere('price', 0)))
            ->when($f['price'] === 'has', fn (Builder $q) => $q->where('price', '>', 0))
            ->when($f['price'] !== 'none' && $f['price_min'] !== null, fn (Builder $q) => $q->where('price', '>=', $f['price_min']))
            ->when($f['price'] !== 'none' && $f['price_max'] !== null, fn (Builder $q) => $q->where('price', '<=', $f['price_max']))
            ->when($f['traffic_min'] !== null, fn (Builder $q) => $q->where('traffic', '>=', $f['traffic_min']))
            ->when($f['traffic_max'] !== null, fn (Builder $q) => $q->where('traffic', '<=', $f['traffic_max']))
            ->when($f['speed_min'] !== null, fn (Builder $q) => $q->where('performance', '>=', $f['speed_min']))
            ->when($f['da_min'] !== null, fn (Builder $q) => $q->where('da', '>=', $f['da_min']))
            ->when($f['da_max'] !== null, fn (Builder $q) => $q->where('da', '<=', $f['da_max']))
            ->when($f['dr_min'] !== null, fn (Builder $q) => $q->where('dr', '>=', $f['dr_min']))
            ->when($f['dr_max'] !== null, fn (Builder $q) => $q->where('dr', '<=', $f['dr_max']))
            ->when($f['spam_max'] !== null, fn (Builder $q) => $q->where('spam_score', '<=', $f['spam_max']))
            // Not twice at the same time: skip contacts still waiting in another campaign.
            ->whereNotExists(fn (QueryBuilder $q) => $this->inCampaigns($q, ['pending'], [
                Campaign::STATUS_SCHEDULED, Campaign::STATUS_SENDING, Campaign::STATUS_PAUSED,
            ]));

        match ($f['outreach']) {
            'new' => $query->whereNotExists(fn (QueryBuilder $q) => $this->inCampaigns($q, self::EMAILED)),
            'no_reply' => $query
                ->whereExists(fn (QueryBuilder $q) => $this->inCampaigns($q, ['sent', 'delivered']))
                ->whereNotExists(fn (QueryBuilder $q) => $this->inCampaigns($q, ['replied'])),
            'replied' => $query->whereExists(fn (QueryBuilder $q) => $this->inCampaigns($q, ['replied'])),
            'not_replied' => $query->whereNotExists(fn (QueryBuilder $q) => $this->inCampaigns($q, ['replied'])),
            default => null,
        };

        return $query
            ->orderByRaw($column.' is null') // empty values last
            ->orderBy($column, $direction)
            ->orderBy('id');
    }

    /** How many contacts match (before the limit). */
    public function count(User $user, array $f): int
    {
        return $this->query($user, $f)->reorder()->count();
    }

    /**
     * The contacts to email: matching ones, at most the limit.
     *
     * @return Collection<int, Contact>
     */
    public function contacts(User $user, array $f): Collection
    {
        return $this->query($user, $f)
            ->limit(min($f['limit'] ?? Campaign::MAX_RECIPIENTS, Campaign::MAX_RECIPIENTS))
            ->get();
    }

    /**
     * One row per email to send: the first email of each contact, or all of them.
     * An address is used once, and never one that unsubscribed before.
     *
     * @param  Collection<int, Contact>  $contacts
     * @return list<array{contact: Contact, email: string}>
     */
    public function recipients(User $user, Collection $contacts, string $sendTo): array
    {
        $unsubscribed = array_flip(CampaignRecipient::query()
            ->whereIn('campaign_id', $user->campaigns()->select('id'))
            ->where('status', 'unsubscribed')
            ->pluck('email')
            ->map(fn ($e) => strtolower((string) $e))
            ->all());

        $rows = [];
        $seen = [];
        foreach ($contacts as $contact) {
            $emails = array_values(array_filter(
                array_map(fn ($e) => strtolower(trim((string) $e)), (array) $contact->emails),
                fn (string $e) => filter_var($e, FILTER_VALIDATE_EMAIL) !== false
            ));
            if ($sendTo !== 'all') {
                $emails = array_slice($emails, 0, 1);
            }

            foreach ($emails as $email) {
                if (isset($seen[$email]) || isset($unsubscribed[$email])) {
                    continue;
                }
                $seen[$email] = true;
                $rows[] = ['contact' => $contact, 'email' => $email];
            }
        }

        return $rows;
    }

    /**
     * Rows of campaign_recipients for the outer contact, with these statuses.
     *
     * @param  list<string>  $statuses
     * @param  list<string>|null  $campaignStatuses
     */
    private function inCampaigns(QueryBuilder $q, array $statuses, ?array $campaignStatuses = null): void
    {
        $q->selectRaw('1')
            ->from('campaign_recipients')
            ->whereColumn('campaign_recipients.contact_id', 'contacts.id')
            ->whereIn('campaign_recipients.status', $statuses);

        if ($campaignStatuses !== null) {
            $q->join('campaigns', 'campaigns.id', '=', 'campaign_recipients.campaign_id')
                ->whereIn('campaigns.status', $campaignStatuses);
        }
    }
}
