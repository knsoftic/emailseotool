<?php

namespace Tests\Support;

use App\Models\EmailAccount;
use App\Services\Webmail\MailStore;
use App\Services\Webmail\MailStoreFactory;
use App\Services\Webmail\SmtpTransportFactory;
use App\Services\Webmail\WebmailException;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * Test doubles for the webmail: one FakeMailStore per mailbox, and an SMTP
 * transport that keeps the sent emails and answers like Postfix.
 */
class FakeWebmail extends MailStoreFactory
{
    /** @var array<int, FakeMailStore> */
    public array $stores = [];

    public CapturingTransport $transport;

    public function __construct()
    {
        $this->transport = new CapturingTransport;
    }

    public function store(EmailAccount $account): FakeMailStore
    {
        return $this->stores[$account->id] ??= new FakeMailStore;
    }

    public function open(EmailAccount $account): MailStore
    {
        if (($reason = $this->unavailableReason($account)) !== null) {
            throw new WebmailException($reason);
        }

        return $this->store($account);
    }

    public function transports(): SmtpTransportFactory
    {
        $transport = $this->transport;

        return new class($this, $transport) extends SmtpTransportFactory
        {
            public function __construct(MailStoreFactory $stores, private CapturingTransport $capture)
            {
                parent::__construct($stores);
            }

            public function make(EmailAccount $from): TransportInterface
            {
                return $this->capture;
            }
        };
    }
}
