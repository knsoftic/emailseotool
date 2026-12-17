<?php

namespace App\Services\Mail;

use App\Models\EmailAccount;

/**
 * Removes the stored mail of mailboxes that are about to be deleted, so an address
 * created again later (maybe for someone else) starts empty.
 */
class MailboxCleaner
{
    public function __construct(private readonly DoveadmClient $doveadm) {}

    /**
     * @param  iterable<EmailAccount>  $accounts
     *
     * @throws MailServerException when the mail could not be removed: do not delete the rows then
     */
    public function empty(iterable $accounts): void
    {
        $emails = [];
        foreach ($accounts as $account) {
            $emails[] = $account->email;
        }

        // No mail server yet: there is no stored mail to remove.
        if ($emails === [] || ! config('mailserver.connected')) {
            return;
        }

        foreach (array_chunk($emails, 25) as $chunk) {
            $this->doveadm->expungeAll($chunk);
        }
    }
}
