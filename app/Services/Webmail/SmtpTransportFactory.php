<?php

namespace App\Services\Webmail;

use App\Models\EmailAccount;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * SMTP connection to the mail server's submission port, logged in as the
 * mailbox through the Dovecot master user (Postfix asks Dovecot to check it).
 * Postfix then applies the same rules as for a mail app: sender must be the
 * mailbox, daily sending limit, DKIM signing.
 */
class SmtpTransportFactory
{
    public function __construct(private readonly MailStoreFactory $stores) {}

    public function make(EmailAccount $from): TransportInterface
    {
        $host = (string) config('webmail.smtp.host');
        $port = (int) config('webmail.smtp.port');

        // Port 465 is SMTP over SSL; other ports use STARTTLS when the server offers it.
        $transport = new EsmtpTransport($host, $port, $port === 465);

        if (MailStoreFactory::isLoopback($host)) {
            // The certificate is for mail.<domain>; on 127.0.0.1 the connection stays on the server.
            $transport->getStream()->setStreamOptions(['ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true,
            ]]);
        }

        $transport->getStream()->setTimeout((float) config('webmail.smtp.timeout'));
        $transport->setUsername($this->stores->login($from->email));
        $transport->setPassword((string) config('mailserver.imap_master.password'));

        return $transport;
    }
}
