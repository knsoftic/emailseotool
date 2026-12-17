<?php

namespace App\Services\Mail;

use App\Models\EmailAccount;
use Illuminate\Support\Facades\Cache;

/**
 * Copies each mailbox's real size and inbox / unread counts from Dovecot into
 * email_accounts (shown in both panels).
 */
class MailboxUsageSync
{
    public const LAST_RUN_KEY = 'mail-usage:last-run';

    public function __construct(private readonly DoveadmClient $doveadm) {}

    /**
     * @return array{synced: int, failed: list<string>}
     *
     * @throws MailServerException when Dovecot cannot be reached at all
     */
    public function sync(int $batch = 25): array
    {
        $synced = 0;
        $failed = [];

        EmailAccount::query()->orderBy('id')->chunk($batch, function ($accounts) use (&$synced, &$failed) {
            $usage = $this->doveadm->mailboxUsage($accounts->pluck('email')->all());

            foreach ($accounts as $account) {
                $row = $usage[$account->email] ?? null;

                if ($row === null || $row['bytes'] === null) {
                    $error = $row['error'] ?? null;
                    $failed[] = $account->email.($error !== null ? " (error {$error})" : '');

                    continue;
                }

                $account->forceFill([
                    'used_bytes' => $row['bytes'],
                    'inbox_messages' => $row['messages'],
                    'inbox_unread' => $row['unread'],
                    'last_synced_at' => now(),
                ])->saveQuietly();

                $synced++;
            }
        });

        Cache::forever(self::LAST_RUN_KEY, ['at' => now()->toIso8601String(), 'synced' => $synced, 'failed' => count($failed)]);

        return ['synced' => $synced, 'failed' => $failed];
    }
}
