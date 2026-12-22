<?php

namespace App\Services\Marketing;

use App\Models\Contact;
use App\Models\EmailAccount;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\Webmail\ComposedMail;
use App\Services\Webmail\MailSender;
use App\Services\Webmail\MailStoreFactory;
use App\Services\Webmail\WebmailException;
use Symfony\Component\Mime\Address;

/**
 * Sends a template, filled in for a contact (or with sample values), to the
 * user's own login email, from one of the user's mailboxes, so they see it in
 * a real inbox before a campaign. It goes the same way as any email (daily
 * limit, copy in Sent); it can only go to the user's own address.
 */
class TestEmail
{
    public function __construct(
        private readonly TemplateRenderer $renderer,
        private readonly MailSender $sender,
        private readonly MailStoreFactory $stores,
    ) {}

    /**
     * @return string|null a warning when the email went out with a problem (e.g. no copy in Sent)
     *
     * @throws WebmailException when it could not be sent
     */
    public function send(User $user, EmailTemplate $template, EmailAccount $account, ?Contact $contact): ?string
    {
        if ($template->user_id !== $user->id || $account->user_id !== $user->id || ($contact !== null && $contact->user_id !== $user->id)) {
            throw new WebmailException('This template, mailbox or contact is not yours.');
        }
        if (! $account->canSend()) {
            throw new WebmailException("{$account->email} cannot send email right now (disabled, or SMTP access is off).");
        }

        $rendered = $this->renderer->render($template, $contact, $user);
        $note = $contact !== null ? 'filled in for '.e($contact->domain) : 'filled in with sample values';
        $html = $rendered['html']
            .'<p style="margin-top:28px;font-size:12px;color:#888888;">Test of your template “'.e($template->name).'”, '.$note.'. '
            .'In campaign emails, an unsubscribe link is added here.</p>';

        $subject = trim(preg_replace('/\s+/', ' ', $rendered['subject']) ?? $rendered['subject']);

        $mail = new ComposedMail(
            from: $account,
            to: [new Address($user->email, (string) $user->name)],
            cc: [],
            bcc: [],
            subject: '[Test] '.$subject,
            html: $html,
        );

        $store = $this->stores->open($account);
        try {
            return $this->sender->send($mail, $store)->warning;
        } finally {
            $store->close();
        }
    }
}
