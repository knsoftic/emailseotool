<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Controllers\User\Concerns\LeadsUsers;
use App\Models\EmailAccount;
use App\Models\User;
use App\Services\Webmail\AttachmentResponse;
use App\Services\Webmail\FolderInfo;
use App\Services\Webmail\HtmlCleaner;
use App\Services\Webmail\MailMessage;
use App\Services\Webmail\MailStore;
use App\Services\Webmail\MailStoreFactory;
use App\Services\Webmail\MessageSummary;
use App\Services\Webmail\SearchCriteria;
use App\Services\Webmail\WebmailException;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * User panel, users with a role that allows "team.messages": the emails their
 * own users receive and send. Only for reading: nothing is marked as read,
 * moved, answered or deleted here.
 *
 * Not shown: Drafts and Trash, and what this panel itself wrote to the user.
 * Those emails carry new passwords and links to set one; with them somebody
 * could take over the account.
 */
class MyUserMailController extends Controller
{
    use LeadsUsers;

    private const HIDDEN_FOLDERS = [FolderInfo::ROLE_DRAFTS, FolderInfo::ROLE_TRASH];

    public function __construct(
        private readonly MailStoreFactory $stores,
        private readonly HtmlCleaner $cleaner,
    ) {}

    public function index(Request $request, User $member, ?int $account = null): View
    {
        $this->ensureMine($request, $member);

        $accounts = $member->emailAccounts()->with('domain')->orderBy('email')->get();
        $account = $account !== null
            ? $accounts->findOrFail($account)
            : ($accounts->firstWhere('is_active', true) ?? $accounts->first());

        $folders = [];
        $current = $page = $error = $store = null;
        $replies = $request->boolean('replies');
        $search = Str::limit(trim((string) $request->query('q', '')), 200, '');

        if ($account !== null) {
            try {
                $store = $this->stores->open($account);
                $folders = $this->shownFolders($store);
                $current = $this->folder($folders, (string) $request->query('folder', 'INBOX'));
                // A search must not find words of the closed emails: that would tell what is in them.
                $page = $store->messages($current->path, max(1, $request->integer('page', 1)), (int) config('webmail.per_page'),
                    new SearchCriteria(text: $search, repliesOnly: $replies, notFrom: $search !== '' ? $this->panelAddress() : ''));
                $this->note($request, $member, $account);
            } catch (WebmailException $e) {
                $error = $e->getMessage();
            } finally {
                $store?->close();
            }
        }

        return view('user.my-users.emails', [
            'user' => $member,
            'accounts' => $accounts,
            'account' => $account,
            'folders' => $folders,
            'current' => $current,
            'page' => $page,
            'replies' => $replies,
            'search' => $search,
            'error' => $error,
            'isHidden' => fn (MessageSummary $message) => $this->isFromPanel($message),
        ]);
    }

    public function show(Request $request, User $member, int $account, int $uid): View|RedirectResponse
    {
        $this->ensureMine($request, $member);
        $account = $this->account($member, $account);
        $store = null;

        try {
            $store = $this->stores->open($account);
            $folders = $this->shownFolders($store);
            $current = $this->folder($folders, (string) $request->query('folder', 'INBOX'));
            $message = $this->message($store, $current, $uid);
            $conversation = array_values(array_filter(
                $store->conversation($message),
                fn (MessageSummary $other) => ! $this->isFromPanel($other) && collect($folders)->contains('path', $other->folder),
            ));
            $this->note($request, $member, $account);
        } catch (WebmailException $e) {
            return redirect()->route('my-users.emails', [$member, $account->id])->with('error', $e->getMessage());
        } finally {
            $store?->close();
        }

        return view('user.my-users.email', [
            'user' => $member,
            'account' => $account,
            'folders' => $folders,
            'current' => $current,
            'message' => $message,
            'conversation' => $conversation,
            'body' => $this->cleaner->readingDocument($message, $request->boolean('images')),
            'showImages' => $request->boolean('images'),
            // Delivery results from the mail server log, for mail this mailbox sent.
            'deliveries' => $current->role === FolderInfo::ROLE_SENT ? $account->deliveriesOf($message->messageId) : null,
        ]);
    }

    public function attachment(Request $request, User $member, int $account, int $uid, int $index): Response
    {
        $this->ensureMine($request, $member);
        $account = $this->account($member, $account);
        $store = null;

        try {
            $store = $this->stores->open($account);
            $current = $this->folder($this->shownFolders($store), (string) $request->query('folder', 'INBOX'));
            $this->message($store, $current, $uid);
            $file = $store->attachment($current->path, $uid, $index);
        } catch (WebmailException $e) {
            abort(404, $e->getMessage());
        } finally {
            $store?->close();
        }

        return AttachmentResponse::make($file, $request->boolean('inline'));
    }

    /** One of the member's own mailboxes (others: 404). */
    private function account(User $member, int $id): EmailAccount
    {
        return $member->emailAccounts()->with('domain')->findOrFail($id);
    }

    /** @return list<FolderInfo> Inbox and Sent first */
    private function shownFolders(MailStore $store): array
    {
        $first = [FolderInfo::ROLE_INBOX => 0, FolderInfo::ROLE_SENT => 1];

        return collect($store->folders())
            ->reject(fn (FolderInfo $folder) => in_array($folder->role, self::HIDDEN_FOLDERS, true))
            ->sortBy(fn (FolderInfo $folder) => $first[$folder->role] ?? 2)
            ->values()
            ->all();
    }

    /**
     * @param  list<FolderInfo>  $folders
     *
     * @throws WebmailException
     */
    private function folder(array $folders, string $path): FolderInfo
    {
        foreach ($folders as $folder) {
            if ($folder->path === $path || (strtoupper($path) === 'INBOX' && $folder->role === FolderInfo::ROLE_INBOX)) {
                return $folder;
            }
        }

        throw new WebmailException('This folder does not exist or is not shown here.');
    }

    /**
     * The email as it is; it stays unread for its owner.
     *
     * @throws WebmailException
     */
    private function message(MailStore $store, FolderInfo $folder, int $uid): MailMessage
    {
        $message = $store->message($folder->path, $uid, markSeen: false);
        if ($this->isFromPanel($message)) {
            throw new WebmailException('This email is from '.config('app.name').' itself and can hold a password or a login link. Only its owner can read it.');
        }

        return $message;
    }

    private function isFromPanel(MailMessage|MessageSummary $message): bool
    {
        return strcasecmp(trim($message->fromEmail), $this->panelAddress()) === 0;
    }

    private function panelAddress(): string
    {
        return trim((string) config('mail.from.address'));
    }

    /** Tells the admin who read whose mailbox, once an hour for each mailbox. */
    private function note(Request $request, User $member, EmailAccount $account): void
    {
        $me = $request->user();

        if (Cache::add("team-mailbox-read:{$me->id}:{$account->id}", true, 3600)) {
            Activity::record($me, 'mailbox.read', "Read the mailbox {$account->email} of {$member->name}");
        }
    }
}
