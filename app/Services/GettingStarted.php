<?php

namespace App\Services;

use App\Models\User;

/**
 * The "Getting started" list on the dashboard: the steps from a new account
 * to the first campaign, each ticked from what the user really did.
 */
class GettingStarted
{
    /**
     * @return list<array{key: string, title: string, text: string, done: bool, url: ?string, action: ?string}>
     */
    public function steps(User $user): array
    {
        $mailbox = $user->emailAccounts()->where('is_active', true)->orderBy('email')->first();

        return [
            [
                'key' => 'mailbox',
                'title' => 'Your mailbox is ready',
                'text' => $mailbox !== null
                    ? "You send and receive email as {$mailbox->email}."
                    : 'Your administrator creates your email address. It shows here when it is ready.',
                'done' => $mailbox !== null,
                'url' => null,
                'action' => null,
            ],
            [
                'key' => 'webmail',
                'title' => 'Open your webmail',
                'text' => 'Read and write email in the browser, like Gmail.',
                'done' => $user->pageViews()->where('route', 'like', 'mail.%')->exists(),
                'url' => $mailbox !== null ? route('mail.start') : null,
                'action' => 'Open webmail',
            ],
            [
                'key' => 'contacts',
                'title' => 'Add your contacts',
                'text' => 'The websites you write to: import an Excel or CSV sheet, or add them one by one.',
                'done' => $user->contacts()->exists(),
                'url' => route('marketing.contacts.import'),
                'action' => 'Import contacts',
            ],
            [
                'key' => 'template',
                'title' => 'Write an email template',
                'text' => 'Your email with {{name}}, {{domain}} and other placeholders, filled in for each contact.',
                'done' => $user->emailTemplates()->exists(),
                'url' => route('marketing.templates.create'),
                'action' => 'Write a template',
            ],
            [
                'key' => 'test',
                'title' => 'Send yourself a test email',
                'text' => 'See your template in a real inbox before anyone else gets it.',
                'done' => $user->activityLogs()->where('action', 'template.test')->exists(),
                'url' => ($template = $user->emailTemplates()->latest('id')->first()) !== null
                    ? route('marketing.templates.edit', $template).'#test-email'
                    : null,
                'action' => 'Send a test',
            ],
            [
                'key' => 'campaign',
                'title' => 'Start your first campaign',
                'text' => 'Pick contacts with filters; the emails go out a few at a time and replies are found for you.',
                'done' => $user->campaigns()->exists(),
                'url' => route('marketing.campaigns.create'),
                'action' => 'New campaign',
            ],
            [
                'key' => 'security',
                'title' => 'Turn on two-factor login',
                'text' => 'A code from your phone at login keeps your account safe even if your password leaks.',
                'done' => $user->hasTwoFactor(),
                'url' => route('two-factor.show'),
                'action' => 'Turn it on',
            ],
        ];
    }
}
