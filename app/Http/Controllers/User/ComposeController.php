<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\EmailAccount;
use App\Services\Webmail\ComposedMail;
use App\Services\Webmail\FolderInfo;
use App\Services\Webmail\HtmlCleaner;
use App\Services\Webmail\MailMessage;
use App\Services\Webmail\MailSender;
use App\Services\Webmail\MailStore;
use App\Services\Webmail\MailStoreFactory;
use App\Services\Webmail\WebmailException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\Mime\Address;

/**
 * Writing email: new, reply, reply all, forward, and drafts. Sending goes through
 * the mail server; when it refuses, the email is kept in Drafts.
 */
class ComposeController extends Controller
{
    private const MODES = ['new', 'reply', 'replyall', 'forward', 'draft'];

    public function __construct(
        private readonly MailStoreFactory $stores,
        private readonly MailSender $sender,
        private readonly HtmlCleaner $cleaner,
        private readonly WebmailController $webmail,
    ) {}

    public function create(Request $request, int $account): View
    {
        $account = $this->webmail->account($request, $account);
        $mode = in_array($request->query('mode'), self::MODES, true) ? $request->query('mode') : 'new';
        $folder = (string) $request->query('folder', 'INBOX');
        $uid = (int) $request->query('uid', 0);

        $form = [
            'from' => $account->id,
            'to' => (string) $request->query('to', ''),
            'cc' => '',
            'bcc' => '',
            'subject' => '',
            'body' => '',
            'mode' => 'new',
            'source_folder' => null,
            'source_uid' => null,
            'draft_uid' => null,
            'keep_folder' => null,
            'keep_uid' => null,
        ];
        $quote = null;
        $keep = [];
        $folders = [];
        $error = null;
        $store = null;

        try {
            $store = $this->stores->open($account);
            $folders = $store->folders();

            if (in_array($mode, ['reply', 'replyall', 'forward'], true) && $uid > 0) {
                $original = $store->message($folder, $uid, false);
                $form = array_merge($form, $this->answerForm($mode, $original, $account), [
                    'mode' => $mode, 'source_folder' => $folder, 'source_uid' => $uid,
                ]);
                $quote = $this->quote($mode, $original, $request);
                if ($mode === 'forward') {
                    $keep = $original->fileAttachments();
                    $form['keep_folder'] = $folder;
                    $form['keep_uid'] = $uid;
                }
            } elseif ($mode === 'draft' && $uid > 0) {
                $draft = $store->message($folder, $uid, false);
                $form = array_merge($form, [
                    'to' => MailMessage::addressList($draft->to),
                    'cc' => MailMessage::addressList($draft->cc),
                    'bcc' => MailMessage::addressList($draft->bcc),
                    'subject' => $draft->subject,
                    'body' => $this->cleaner->clean($draft->html ?? $this->cleaner->textToHtml((string) $draft->text)),
                    'draft_uid' => $uid,
                    'keep_folder' => $folder,
                    'keep_uid' => $uid,
                ]);
                $keep = $draft->fileAttachments();

                // A draft of a reply or forward: the quoted email comes back too.
                if ($draft->webmailSource !== null && preg_match('/^(reply|replyall|forward);(.+);(\d+)$/', $draft->webmailSource, $m)) {
                    $form = array_merge($form, ['mode' => $m[1], 'source_folder' => $m[2], 'source_uid' => (int) $m[3]]);
                    try {
                        $quote = $this->quote($m[1], $store->message($m[2], (int) $m[3], false), $request);
                    } catch (WebmailException) {
                        // The original was deleted: the draft is still sent, without the quote.
                    }
                }
            }
        } catch (WebmailException $e) {
            $error = $e->getMessage();
        } finally {
            $store?->close();
        }

        return view('user.mail.compose', [
            'account' => $account,
            'accounts' => $this->webmail->accounts($request),
            'fromAccounts' => $this->fromAccounts($request),
            'folders' => $folders,
            'folder' => $folder,
            'current' => null,
            'form' => $form,
            'quote' => $quote,
            'keep' => $keep,
            'error' => $error,
        ]);
    }

    public function store(Request $request, int $account): RedirectResponse
    {
        $account = $this->webmail->account($request, $account);
        $maxKb = (int) config('webmail.attachments.max_total_mb') * 1024;

        $data = $request->validate([
            'action' => ['required', 'in:send,draft'],
            'from' => ['required', 'integer'],
            'to' => ['nullable', 'string', 'max:5000'],
            'cc' => ['nullable', 'string', 'max:5000'],
            'bcc' => ['nullable', 'string', 'max:5000'],
            'subject' => ['nullable', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:5000000'],
            'mode' => ['nullable', 'in:'.implode(',', self::MODES)],
            'source_folder' => ['nullable', 'string', 'max:255'],
            'source_uid' => ['nullable', 'integer', 'min:1'],
            'draft_uid' => ['nullable', 'integer', 'min:1'],
            'keep_folder' => ['nullable', 'string', 'max:255'],
            'keep_uid' => ['nullable', 'integer', 'min:1'],
            'keep' => ['nullable', 'array', 'max:20'],
            'keep.*' => ['integer', 'min:0'],
            'attachments' => ['nullable', 'array', 'max:'.(int) config('webmail.attachments.max_files')],
            'attachments.*' => ['file', 'max:'.$maxKb],
        ], [
            'attachments.*.max' => 'Each file can be at most '.config('webmail.attachments.max_total_mb').' MB.',
            'attachments.max' => 'At most '.config('webmail.attachments.max_files').' files per email.',
        ]);

        $from = $this->fromAccounts($request)->firstWhere('id', (int) $data['from'])
            ?? throw ValidationException::withMessages(['from' => 'Choose one of your active mailboxes.']);

        $to = $this->addresses('to', $data['to'] ?? '');
        $cc = $this->addresses('cc', $data['cc'] ?? '');
        $bcc = $this->addresses('bcc', $data['bcc'] ?? '');
        $uploads = $this->uploads($request);
        $sending = $data['action'] === 'send';

        if ($sending && $to === [] && $cc === [] && $bcc === []) {
            throw ValidationException::withMessages(['to' => 'Add at least one recipient.']);
        }

        $source = null;
        $target = null;

        try {
            $source = $this->stores->open($account);
            $target = $from->id === $account->id ? $source : $this->stores->open($from);

            $mode = $data['mode'] ?? 'new';
            $original = null;
            if (in_array($mode, ['reply', 'replyall', 'forward'], true) && ! empty($data['source_folder']) && ! empty($data['source_uid'])) {
                try {
                    $original = $source->message($data['source_folder'], (int) $data['source_uid'], false);
                } catch (WebmailException) {
                    $original = null; // deleted meanwhile: sent without the quote
                }
            }

            $kept = $this->keptAttachments($source, $data);
            $this->checkSize($uploads, $kept);

            $mail = new ComposedMail(
                from: $from,
                to: $to,
                cc: $cc,
                bcc: $bcc,
                subject: trim((string) ($data['subject'] ?? '')),
                html: (string) ($data['body'] ?? ''),
                uploads: $uploads,
                keptAttachments: $kept,
                inReplyTo: $original !== null && $mode !== 'forward' ? ($original->messageId ?: null) : null,
                references: $original !== null && $mode !== 'forward' && $original->messageId !== ''
                    ? array_merge($original->references, [$original->messageId]) : [],
                quoteHtml: $original !== null ? $this->quote($mode, $original, $request) : null,
                source: $original !== null ? $mode.';'.$data['source_folder'].';'.$data['source_uid'] : null,
            );

            $draftUid = isset($data['draft_uid']) ? (int) $data['draft_uid'] : null;

            if (! $sending) {
                $uid = $this->sender->saveDraft($mail, $target, $target === $source ? $draftUid : null);
                $this->dropOldDraft($source, $target, $draftUid);

                return $this->openDraft($from, $target, $uid, 'Draft saved.');
            }

            try {
                $result = $this->sender->send($mail, $target);
            } catch (WebmailException $e) {
                // Nothing is lost: the email waits in Drafts.
                try {
                    $uid = $this->sender->saveDraft($mail, $target, $target === $source ? $draftUid : null);
                    $this->dropOldDraft($source, $target, $draftUid);

                    return $this->openDraft($from, $target, $uid, null, $e->getMessage().' Your email is kept in Drafts.');
                } catch (WebmailException) {
                    throw $e;
                }
            }

            if ($draftUid !== null) {
                $this->quietly(fn () => $source->delete($source->rolePath(FolderInfo::ROLE_DRAFTS), [$draftUid]));
            }
            if ($original !== null && in_array($mode, ['reply', 'replyall'], true)) {
                $this->quietly(fn () => $source->setAnswered($original->folder, [$original->uid]));
            }
        } catch (WebmailException $e) {
            return back()->withInput()->with('error', $e->getMessage()
                .($uploads !== [] ? ' Please attach the files again.' : ''));
        } finally {
            $target?->close();
            $source?->close();
        }

        Cache::forget($this->webmail->unreadCacheKey($request));

        $redirect = redirect()->route('mail.index', [$from->id])
            ->with('success', 'Email sent. The mail server answered: '.$result->response);

        return $result->warning !== null ? $redirect->with('error', $result->warning) : $redirect;
    }

    /** To, Cc and subject of a reply, reply-all or forward. */
    private function answerForm(string $mode, MailMessage $original, EmailAccount $account): array
    {
        $subject = $original->subject;

        if ($mode === 'forward') {
            return [
                'subject' => preg_match('/^(fwd?|fw):/i', $subject) ? $subject : 'Fwd: '.$subject,
            ];
        }

        // Only the mailbox that answers is left out (the user's other mailboxes may be the other side).
        $self = strtolower($account->email);
        $sentByMe = strtolower($original->fromEmail) === $self;
        $sender = $original->replyTo ?: [['name' => $original->fromName, 'email' => $original->fromEmail]];

        // Replying to our own sent email answers its recipients.
        $to = $sentByMe ? $original->to : $sender;
        $cc = [];

        if ($mode === 'replyall') {
            $to = array_merge($to, $sentByMe ? [] : $original->to);
            $cc = $original->cc;
        }

        $seen = [];
        $clean = function (array $list) use (&$seen, $self) {
            return array_values(array_filter($list, function ($a) use (&$seen, $self) {
                $email = strtolower($a['email']);
                if ($email === '' || isset($seen[$email]) || $email === $self) {
                    return false;
                }

                return $seen[$email] = true;
            }));
        };
        $to = $clean($to);
        $cc = $clean($cc);

        // An email the mailbox sent to itself: the reply goes back to it.
        if ($to === [] && $cc === []) {
            $to = $sentByMe ? $original->to : $sender;
        }

        return [
            'to' => MailMessage::addressList($to),
            'cc' => MailMessage::addressList($cc),
            'subject' => preg_match('/^re:/i', $subject) ? $subject : 'Re: '.$subject,
        ];
    }

    /** The quoted (reply) or forwarded email, added under what the user writes. */
    private function quote(string $mode, MailMessage $original, Request $request): string
    {
        $body = $original->html !== null && trim($original->html) !== ''
            ? $original->html
            : $this->cleaner->textToHtml((string) $original->text);
        foreach ($original->inlineImages as $contentId => $dataUri) {
            $body = str_ireplace('cid:'.$contentId, $dataUri, $body);
        }
        $body = $this->cleaner->clean($body);

        $date = $original->date !== null
            ? $request->user()->localTime($original->date)->format('D, j M Y \a\t H:i')
            : '';
        $sender = e($original->fromName !== '' ? $original->fromName.' <'.$original->fromEmail.'>' : $original->fromEmail);

        if ($mode === 'forward') {
            $lines = ['---------- Forwarded message ---------', 'From: '.$sender, 'Date: '.e($date), 'Subject: '.e($original->subject),
                'To: '.e(MailMessage::addressList($original->to))];
            if ($original->cc !== []) {
                $lines[] = 'Cc: '.e(MailMessage::addressList($original->cc));
            }

            return '<br><div class="webmail-quote"><p>'.implode('<br>', $lines).'</p>'.$body.'</div>';
        }

        return '<br><div class="webmail-quote"><p>On '.e($date).', '.$sender.' wrote:</p>'
            .'<blockquote style="margin:0 0 0 .8ex;border-left:2px solid #ccc;padding-left:1ex">'.$body.'</blockquote></div>';
    }

    /** @return list<Address> */
    private function addresses(string $field, string $value): array
    {
        [$valid, $invalid] = MailSender::parseAddresses($value);

        if ($invalid !== []) {
            throw ValidationException::withMessages([$field => 'Not a valid email address: '.implode(', ', array_slice($invalid, 0, 3))]);
        }

        return $valid;
    }

    /** @return list<UploadedFile> */
    private function uploads(Request $request): array
    {
        $files = array_values(array_filter((array) $request->file('attachments', []), fn ($f) => $f instanceof UploadedFile));
        $blocked = (array) config('webmail.attachments.blocked_extensions');

        foreach ($files as $file) {
            if (! $file->isValid()) {
                throw ValidationException::withMessages(['attachments' => 'The file "'.$file->getClientOriginalName().'" did not upload completely. Please try again.']);
            }
            $extension = strtolower(pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));
            if (in_array($extension, $blocked, true)) {
                throw ValidationException::withMessages(['attachments' => '".'.$extension.'" files cannot be sent (programs and scripts are blocked by mail providers). Put the file in a .zip, or share it as a link.']);
            }
        }

        return $files;
    }

    /** Attachments taken over from the forwarded email or from the draft. */
    private function keptAttachments(MailStore $source, array $data): array
    {
        $indexes = array_values(array_unique(array_map('intval', $data['keep'] ?? [])));
        if ($indexes === [] || empty($data['keep_folder']) || empty($data['keep_uid'])) {
            return [];
        }

        return array_map(
            fn (int $index) => $source->attachment($data['keep_folder'], (int) $data['keep_uid'], $index),
            $indexes
        );
    }

    private function checkSize(array $uploads, array $kept): void
    {
        $bytes = array_sum(array_map(fn (UploadedFile $f) => (int) $f->getSize(), $uploads))
            + array_sum(array_map(fn (array $f) => strlen($f['contents']), $kept));
        $max = (int) config('webmail.attachments.max_total_mb');

        if ($bytes > $max * 1048576) {
            throw ValidationException::withMessages(['attachments' => "All attachments together can be at most {$max} MB (the mail server takes emails up to 25 MB)."]);
        }
        if (count($uploads) + count($kept) > (int) config('webmail.attachments.max_files')) {
            throw ValidationException::withMessages(['attachments' => 'At most '.config('webmail.attachments.max_files').' files per email.']);
        }
    }

    /** A draft moved to another mailbox (From changed): remove the old one. */
    private function dropOldDraft(MailStore $source, MailStore $target, ?int $draftUid): void
    {
        if ($draftUid !== null && $target !== $source) {
            $this->quietly(fn () => $source->delete($source->rolePath(FolderInfo::ROLE_DRAFTS), [$draftUid]));
        }
    }

    private function openDraft(EmailAccount $from, MailStore $store, ?int $uid, ?string $success, ?string $error = null): RedirectResponse
    {
        $drafts = $store->rolePath(FolderInfo::ROLE_DRAFTS);
        $redirect = $uid !== null
            ? redirect()->route('mail.compose', [$from->id, 'mode' => 'draft', 'folder' => $drafts, 'uid' => $uid])
            : redirect()->route('mail.index', [$from->id, 'folder' => $drafts]);

        if ($success !== null) {
            $redirect->with('success', $success);
        }

        return $error !== null ? $redirect->with('error', $error) : $redirect;
    }

    /** Mailboxes the user can send from. */
    private function fromAccounts(Request $request)
    {
        return $request->user()->emailAccounts()->with('domain')->where('is_active', true)->orderBy('email')->get();
    }

    private function quietly(callable $work): void
    {
        try {
            $work();
        } catch (WebmailException) {
            // The email was sent; a failed clean-up must not hide that.
        }
    }
}
