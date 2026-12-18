<?php

namespace App\Services\Webmail;

use App\Models\EmailAccount;
use DirectoryTree\ImapEngine\Mailbox;

/**
 * Opens a user's mailbox on the mail server (IMAP, Dovecot master user login).
 */
class MailStoreFactory
{
    /** Whether the webmail can work: mail server connected and master login known. */
    public function available(): bool
    {
        return (bool) config('mailserver.connected')
            && (string) config('mailserver.imap_master.password') !== '';
    }

    /** Why a mailbox cannot be opened, or null. */
    public function unavailableReason(EmailAccount $account): ?string
    {
        return match (true) {
            ! $this->available() => 'The webmail opens once the mail server is connected. Please ask the administrator.',
            // aaPanel can disable it in PHP; IMAP and SMTP connections need it.
            ! function_exists('stream_socket_client') => 'The webmail cannot reach the mail server: the PHP function stream_socket_client is disabled (aaPanel → PHP → Disabled functions). Please ask the administrator.',
            ! $account->is_active => 'This mailbox is disabled by the administrator.',
            $account->domain !== null && ! $account->domain->is_active => 'The domain of this mailbox is disabled by the administrator.',
            default => null,
        };
    }

    public function open(EmailAccount $account): MailStore
    {
        if (($reason = $this->unavailableReason($account)) !== null) {
            throw new WebmailException($reason);
        }

        $host = (string) config('webmail.imap.host');

        return new ImapMailStore(new Mailbox([
            'host' => $host,
            'port' => (int) config('webmail.imap.port'),
            'encryption' => config('webmail.imap.encryption') === 'none' ? null : (string) config('webmail.imap.encryption'),
            'validate_cert' => ! self::isLoopback($host),
            'timeout' => (int) config('webmail.imap.timeout'),
            'username' => $this->login($account->email),
            'password' => (string) config('mailserver.imap_master.password'),
        ]), (int) config('webmail.cross_folder_limit'));
    }

    /** "<mailbox>*<master user>", or the plain address when no master user is set (test servers). */
    public function login(string $email): string
    {
        $master = (string) config('mailserver.imap_master.user');

        return $master !== '' ? $email.config('webmail.master_separator').$master : $email;
    }

    public static function isLoopback(string $host): bool
    {
        return in_array(strtolower(trim($host, '[]')), ['127.0.0.1', 'localhost', '::1'], true);
    }
}
