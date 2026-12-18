<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\EmailAccount;
use App\Models\EmailLog;
use App\Services\Webmail\FolderInfo;
use App\Services\Webmail\HtmlCleaner;
use App\Services\Webmail\MailStoreFactory;
use App\Services\Webmail\SearchCriteria;
use App\Services\Webmail\WebmailException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Webmail: folders, message lists, reading, and actions on messages.
 * The mail is read live from the mail server (IMAP); nothing is stored here.
 */
class WebmailController extends Controller
{
    /** The "Starred" view (not an IMAP folder). */
    public const STARRED = '@starred';

    public function __construct(
        private readonly MailStoreFactory $stores,
        private readonly HtmlCleaner $cleaner,
    ) {}

    /** /mail: the first mailbox of the user. */
    public function start(Request $request): RedirectResponse|View
    {
        $accounts = $request->user()->emailAccounts()->orderBy('email')->get();

        if ($accounts->isEmpty()) {
            return view('user.mail.empty');
        }

        $first = $accounts->firstWhere('is_active', true) ?? $accounts->first();

        return redirect()->route('mail.index', $first->id);
    }

    public function index(Request $request, int $account): View
    {
        $account = $this->account($request, $account);
        $folder = (string) $request->query('folder', 'INBOX');
        $search = $this->searchCriteria($request);
        $allFolders = $request->query('in') === 'all';
        $pageNumber = max(1, (int) $request->query('page', 1));
        $perPage = (int) config('webmail.per_page');

        $folders = [];
        $page = null;
        $error = null;
        $store = null;

        try {
            $store = $this->stores->open($account);
            $folders = $store->folders();

            if ($folder === self::STARRED) {
                $page = $store->messagesAcross($this->listedPaths($folders), new SearchCriteria(
                    text: $search?->text ?? '', from: $search?->from ?? '', subject: $search?->subject ?? '',
                    body: $search?->body ?? '', since: $search?->since, until: $search?->until, flaggedOnly: true,
                ), $pageNumber, $perPage);
            } elseif ($search !== null && $allFolders) {
                $page = $store->messagesAcross($this->listedPaths($folders), $search, $pageNumber, $perPage);
            } else {
                $page = $store->messages($folder, $pageNumber, $perPage, $search);
            }
        } catch (WebmailException $e) {
            $error = $e->getMessage();
        } finally {
            $store?->close();
        }

        return view('user.mail.index', [
            'account' => $account,
            'accounts' => $this->accounts($request),
            'folders' => $folders,
            'folder' => $folder,
            'current' => $this->currentFolder($folders, $folder),
            'page' => $page,
            'search' => $search,
            'allFolders' => $allFolders,
            'error' => $error,
        ]);
    }

    public function show(Request $request, int $account, int $uid): View|RedirectResponse
    {
        $account = $this->account($request, $account);
        $folder = (string) $request->query('folder', 'INBOX');
        $store = null;

        try {
            $store = $this->stores->open($account);
            $folders = $store->folders();
            $current = $this->currentFolder($folders, $folder);

            // A draft opens in the editor.
            if ($current?->role === FolderInfo::ROLE_DRAFTS) {
                return redirect()->route('mail.compose', [$account->id, 'mode' => 'draft', 'folder' => $folder, 'uid' => $uid]);
            }

            $message = $store->message($folder, $uid);
            $conversation = $store->conversation($message);
        } catch (WebmailException $e) {
            return redirect()->route('mail.index', [$account->id, 'folder' => $folder])->with('error', $e->getMessage());
        } finally {
            $store?->close();
        }

        $body = $this->cleaner->readingDocument($message, $request->boolean('images'));

        // Delivery results from the mail server log, for mail this mailbox sent.
        $deliveries = $current?->role === FolderInfo::ROLE_SENT && $message->messageId !== ''
            ? EmailLog::where('email_account_id', $account->id)
                ->where('direction', EmailLog::DIRECTION_OUT)
                ->where('message_id', $message->messageId)
                ->orderBy('to_email')
                ->get()
            : null;

        return view('user.mail.show', [
            'account' => $account,
            'accounts' => $this->accounts($request),
            'folders' => $folders,
            'folder' => $folder,
            'current' => $current,
            'message' => $message,
            'conversation' => $conversation,
            'body' => $body,
            'showImages' => $request->boolean('images'),
            'deliveries' => $deliveries,
        ]);
    }

    public function attachment(Request $request, int $account, int $uid, int $index): Response
    {
        $account = $this->account($request, $account);
        $folder = (string) $request->query('folder', 'INBOX');
        $store = null;

        try {
            $store = $this->stores->open($account);
            $file = $store->attachment($folder, $uid, $index);
        } catch (WebmailException $e) {
            abort(404, $e->getMessage());
        } finally {
            $store?->close();
        }

        $type = $file['contentType'] ?: 'application/octet-stream';
        $image = in_array($type, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true);
        $inline = $image && $request->boolean('inline');
        $fallback = Str::ascii($file['filename']) ?: 'attachment';

        return response($file['contents'], 200, [
            'Content-Type' => $inline ? $type : ($image ? $type : 'application/octet-stream'),
            'Content-Length' => (string) strlen($file['contents']),
            'Content-Disposition' => HeaderUtils::makeDisposition(
                $inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT,
                $file['filename'],
                str_replace(['%', '/', '\\'], '_', $fallback),
            ),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Actions on one or more messages: read, unread, star, unstar, archive, spam,
     * notspam, move, delete (to Trash; for good in Trash, Spam and Drafts).
     */
    public function update(Request $request, int $account): RedirectResponse
    {
        $account = $this->account($request, $account);

        $data = $request->validate([
            'folder' => ['required', 'string', 'max:255'],
            'uids' => ['required_without:items', 'array', 'max:200'],
            'uids.*' => ['integer', 'min:1'],
            // Starred and all-folder search: "uid:folder" for emails from several folders.
            'items' => ['required_without:uids', 'array', 'max:200'],
            'items.*' => ['string', 'regex:/^\d+:.+$/', 'max:300'],
            'action' => ['required', 'in:read,unread,star,unstar,archive,spam,notspam,move,delete'],
            'target' => ['nullable', 'string', 'max:255'],
            'back' => ['nullable', 'string', 'max:2000'],
        ], [
            'uids.required_without' => 'Select at least one email.',
            'items.required_without' => 'Select at least one email.',
        ]);

        $folder = $data['folder'];
        $groups = [];
        foreach ($data['uids'] ?? [] as $uid) {
            $groups[$folder][] = (int) $uid;
        }
        foreach ($data['items'] ?? [] as $item) {
            [$uid, $path] = explode(':', $item, 2);
            $groups[$path][] = (int) $uid;
        }
        $count = array_sum(array_map('count', $groups));
        $emails = $count === 1 ? '1 email' : "{$count} emails";
        $store = null;
        $leavesFolder = false;

        try {
            $store = $this->stores->open($account);
            $folders = $store->folders();

            foreach ($groups as $folder => $uids) {
                $role = $this->currentFolder($folders, $folder)?->role
                    ?? throw new WebmailException('That folder no longer exists.');

                switch ($data['action']) {
                    case 'read':
                    case 'unread':
                        $store->setSeen($folder, $uids, $data['action'] === 'read');
                        $message = $emails.' marked as '.$data['action'].'.';
                        $leavesFolder = $data['action'] === 'unread';
                        break;
                    case 'star':
                    case 'unstar':
                        $store->setFlagged($folder, $uids, $data['action'] === 'star');
                        $message = $data['action'] === 'star' ? 'Starred.' : 'Star removed.';
                        break;
                    case 'archive':
                        $store->move($folder, $uids, $store->rolePath(FolderInfo::ROLE_ARCHIVE));
                        $message = $emails.' archived.';
                        $leavesFolder = true;
                        break;
                    case 'spam':
                        $store->move($folder, $uids, $store->rolePath(FolderInfo::ROLE_SPAM));
                        $message = $emails.' moved to Spam.';
                        $leavesFolder = true;
                        break;
                    case 'notspam':
                        $store->move($folder, $uids, $store->rolePath(FolderInfo::ROLE_INBOX));
                        $message = $emails.' moved to the Inbox.';
                        $leavesFolder = true;
                        break;
                    case 'move':
                        $target = $this->currentFolder($folders, (string) ($data['target'] ?? ''))
                            ?? throw new WebmailException('Choose the folder to move to.');
                        $store->move($folder, $uids, $target->path);
                        $message = $emails.' moved to '.$target->label().'.';
                        $leavesFolder = true;
                        break;
                    default: // delete
                        if (in_array($role, [FolderInfo::ROLE_TRASH, FolderInfo::ROLE_SPAM, FolderInfo::ROLE_DRAFTS], true)) {
                            $store->delete($folder, $uids);
                            $message = $emails.' deleted for good.';
                        } else {
                            $store->move($folder, $uids, $store->rolePath(FolderInfo::ROLE_TRASH));
                            $message = $emails.' moved to Trash.';
                        }
                        $leavesFolder = true;
                }
            }
        } catch (WebmailException $e) {
            return $this->back($data['back'] ?? null, $account, $data['folder'], false)->with('error', $e->getMessage());
        } finally {
            $store?->close();
        }

        Cache::forget($this->unreadCacheKey($request));

        return $this->back($data['back'] ?? null, $account, $data['folder'], $leavesFolder)->with('success', $message);
    }

    /**
     * New-mail check for the panel (JSON): unread count and newest unread email
     * of each mailbox's Inbox. Cached for 30 seconds.
     */
    public function unread(Request $request): JsonResponse
    {
        if (! $this->stores->available()) {
            return response()->json(['available' => false, 'total' => 0, 'accounts' => []]);
        }

        $accounts = Cache::remember($this->unreadCacheKey($request), 30, function () use ($request) {
            $result = [];

            foreach ($request->user()->emailAccounts()->with('domain')->where('is_active', true)->orderBy('email')->get() as $account) {
                if ($this->stores->unavailableReason($account) !== null) {
                    continue;
                }

                $store = null;
                try {
                    $store = $this->stores->open($account);
                    $status = $store->inboxStatus();
                    $latest = $status['latest'];
                    $result[] = [
                        'id' => $account->id,
                        'email' => $account->email,
                        'unseen' => $status['unseen'],
                        'uidnext' => $status['uidnext'],
                        'url' => route('mail.index', $account->id),
                        'latest' => $latest === null ? null : [
                            'from' => $latest->fromLabel(),
                            'subject' => $latest->subject !== '' ? $latest->subject : '(no subject)',
                            'url' => route('mail.show', [$account->id, $latest->uid, 'folder' => $latest->folder]),
                        ],
                    ];
                } catch (Throwable) {
                    // Mailbox not reachable right now: left out of this check.
                } finally {
                    $store?->close();
                }
            }

            return $result;
        });

        return response()->json([
            'available' => true,
            'total' => array_sum(array_column($accounts, 'unseen')),
            'accounts' => $accounts,
        ]);
    }

    public function unreadCacheKey(Request $request): string
    {
        return 'webmail-unread:'.$request->user()->id;
    }

    /** One of the user's own mailboxes (others: 404). */
    public function account(Request $request, int $id): EmailAccount
    {
        return $request->user()->emailAccounts()->with('domain')->findOrFail($id);
    }

    /** @return Collection<int, EmailAccount> */
    public function accounts(Request $request)
    {
        return $request->user()->emailAccounts()->orderBy('email')->get();
    }

    /** @param list<FolderInfo> $folders */
    public function currentFolder(array $folders, string $path): ?FolderInfo
    {
        foreach ($folders as $folder) {
            if ($folder->path === $path || (strtoupper($path) === 'INBOX' && $folder->role === FolderInfo::ROLE_INBOX)) {
                return $folder;
            }
        }

        return null;
    }

    /**
     * Folders searched together (Starred, search in all folders): all but Spam and Trash.
     *
     * @param  list<FolderInfo>  $folders
     * @return list<string>
     */
    private function listedPaths(array $folders): array
    {
        return array_values(array_map(
            fn (FolderInfo $f) => $f->path,
            array_filter($folders, fn (FolderInfo $f) => ! in_array($f->role, [FolderInfo::ROLE_SPAM, FolderInfo::ROLE_TRASH], true))
        ));
    }

    private function searchCriteria(Request $request): ?SearchCriteria
    {
        $date = function (?string $value): ?Carbon {
            if ($value === null || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                return null;
            }
            try {
                return Carbon::createFromFormat('Y-m-d', $value)->startOfDay();
            } catch (Throwable) {
                return null;
            }
        };

        $text = fn (string $key) => Str::limit(trim((string) $request->query($key, '')), 200, '');

        $criteria = new SearchCriteria(
            text: $text('q'),
            from: $text('from'),
            subject: $text('subject'),
            body: $text('body'),
            since: $date($request->query('since')),
            until: $date($request->query('until')),
            unreadOnly: $request->boolean('unread'),
        );

        return $criteria->isEmpty() ? null : $criteria;
    }

    /**
     * Back to where the action came from. A single opened message that left its
     * folder (archived, deleted...) goes back to the folder list instead.
     */
    private function back(?string $back, EmailAccount $account, string $folder, bool $leavesFolder): RedirectResponse
    {
        $list = route('mail.index', [$account->id, 'folder' => $folder]);
        $prefix = url('/mail/'.$account->id);

        if ($back === null || ! str_starts_with($back, $prefix)) {
            return redirect()->to($list);
        }
        if ($leavesFolder && str_contains(parse_url($back, PHP_URL_PATH) ?? '', '/message/')) {
            return redirect()->to($list);
        }

        return redirect()->to($back);
    }
}
