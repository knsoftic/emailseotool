<?php

namespace App\Services\Admin;

use App\Console\Commands\SendCampaigns;
use App\Services\Dns\DnsResolver;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * The work still open on the platform (from the project plan), shown on the
 * admin dashboard. Every item checks the real thing - a route, a table, a DNS
 * record - so it leaves the list by itself once that is in place.
 */
class PendingWork
{
    /** How long the reverse DNS answer is kept (seconds). */
    private const PTR_CACHE_SECONDS = 600;

    public function __construct(private readonly DnsResolver $dns) {}

    /**
     * Items that are not done yet, in plan order.
     *
     * @return list<array{phase: string, title: string, detail: string, icon: string}>
     */
    public function open(): array
    {
        $open = [];
        foreach ($this->items() as $item) {
            if (! ($item['done'])()) {
                unset($item['done']);
                $open[] = $item;
            }
        }

        return $open;
    }

    /**
     * @return list<array{phase: string, title: string, detail: string, icon: string, done: Closure(): bool}>
     */
    private function items(): array
    {
        return [
            [
                'phase' => 'Server',
                'title' => 'Reverse DNS (PTR) for the mail server',
                'detail' => $this->ptrDetail(),
                'icon' => 'bi-arrow-left-right',
                'done' => fn () => $this->ptrIsSet(),
            ],
            [
                'phase' => 'Server',
                'title' => 'Scheduler (cron) for campaign sending',
                'detail' => 'Campaign emails, delivery and reply checks run every minute through Laravel\'s scheduler. '
                    .'Add this cron job for the web user (www): * * * * * cd '.base_path().' && php artisan schedule:run >> /dev/null 2>&1',
                'icon' => 'bi-clock-history',
                'done' => fn () => SendCampaigns::schedulerRuns(),
            ],
            [
                'phase' => 'Phase 6',
                'title' => 'Campaigns: send a template to chosen contacts',
                'detail' => 'Pick contacts (or a filter) and a template, then send from one of the user\'s mailboxes.',
                'icon' => 'bi-send',
                'done' => fn () => Route::has('marketing.campaigns.create'),
            ],
            [
                'phase' => 'Phase 6',
                'title' => 'Campaign reports: who got the email and who did not',
                'detail' => 'Per contact: sent, delivered, bounced, failed, opens, clicks and unsubscribes.',
                'icon' => 'bi-clipboard-data',
                'done' => fn () => Route::has('marketing.campaigns.report'),
            ],
            [
                'phase' => 'Phase 6',
                'title' => 'Unsubscribe link in every marketing email',
                'detail' => 'A contact who unsubscribes is never emailed by that user again.',
                'icon' => 'bi-envelope-slash',
                'done' => fn () => Route::has('marketing.unsubscribe'),
            ],
            [
                'phase' => 'Phase 6',
                'title' => 'Campaign scheduling',
                'detail' => 'Send a campaign later, at a chosen date and time.',
                'icon' => 'bi-calendar-event',
                'done' => fn () => Schema::hasColumn('campaigns', 'scheduled_at'),
            ],
            [
                'phase' => 'Phase 6',
                'title' => 'Opens and clicks in campaign reports (optional)',
                'detail' => 'Needs a tracking picture and rewritten links in every email, which send cold emails to spam more often. '
                    .'Replies, delivered and not delivered are already tracked.',
                'icon' => 'bi-eye',
                'done' => fn () => Schema::hasColumn('campaign_recipients', 'opened_at'),
            ],
            [
                'phase' => 'Phase 7',
                'title' => 'Subscription plans',
                'detail' => 'Plans with their own storage, sending limit and expiry, given to users.',
                'icon' => 'bi-box-seam',
                'done' => fn () => Schema::hasTable('plans'),
            ],
            [
                'phase' => 'Phase 8',
                'title' => 'Two-factor login',
                'detail' => 'A code from an authenticator app after the password, for admins and users.',
                'icon' => 'bi-shield-lock',
                'done' => fn () => Schema::hasColumn('users', 'two_factor_secret'),
            ],
            [
                'phase' => 'Phase 9',
                'title' => 'Full test round with a written report',
                'detail' => 'Sending, receiving, reply, attachments, several users, security and speed; written up in docs/test-report.md.',
                'icon' => 'bi-ui-checks',
                'done' => fn () => is_file(base_path('docs/test-report.md')),
            ],
        ];
    }

    /** The server IP resolves back to the mail host name. */
    private function ptrIsSet(): bool
    {
        [$ip, $host] = $this->mailServer();
        if ($ip === '' || $host === '') {
            return false;
        }

        return Cache::remember('pending-work:ptr:'.$ip, self::PTR_CACHE_SECONDS, fn () => $this->dns->ptr($ip) === $host);
    }

    private function ptrDetail(): string
    {
        [$ip, $host] = $this->mailServer();
        if ($ip === '' || $host === '') {
            return 'Set MAIL_SERVER_IP and MAIL_SERVER_HOSTNAME in .env first.';
        }

        return "Hostinger hPanel → VPS → Settings → PTR: set {$ip} to {$host}. Gmail and Outlook trust the server more with it.";
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function mailServer(): array
    {
        return [
            trim((string) config('mailserver.ip')),
            rtrim(strtolower(trim((string) config('mailserver.hostname'))), '.'),
        ];
    }
}
