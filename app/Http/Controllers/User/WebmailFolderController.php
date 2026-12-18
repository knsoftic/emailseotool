<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\Webmail\MailStore;
use App\Services\Webmail\MailStoreFactory;
use App\Services\Webmail\WebmailException;
use DirectoryTree\ImapEngine\Support\Str as ImapStr;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The user's own webmail folders: create, rename, delete. Inbox, Sent, Drafts,
 * Archive, Spam and Trash stay as they are.
 */
class WebmailFolderController extends Controller
{
    public function __construct(
        private readonly MailStoreFactory $stores,
        private readonly WebmailController $webmail,
    ) {}

    public function store(Request $request, int $account): RedirectResponse
    {
        $account = $this->webmail->account($request, $account);
        $data = $request->validate(['name' => ['required', 'string', 'max:40']]);

        return $this->change($account->id, function ($store) use ($data) {
            $store->createFolder($data['name']);

            return ['Folder "'.trim($data['name']).'" created.', ImapStr::toImapUtf7(trim($data['name']))];
        }, $account);
    }

    public function update(Request $request, int $account): RedirectResponse
    {
        $account = $this->webmail->account($request, $account);
        $data = $request->validate([
            'path' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:40'],
        ]);

        return $this->change($account->id, function ($store) use ($data) {
            $store->renameFolder($data['path'], $data['name']);

            return ['Folder renamed to "'.trim($data['name']).'".', ImapStr::toImapUtf7(trim($data['name']))];
        }, $account);
    }

    public function destroy(Request $request, int $account): RedirectResponse
    {
        $account = $this->webmail->account($request, $account);
        $data = $request->validate(['path' => ['required', 'string', 'max:255']]);

        return $this->change($account->id, function ($store) use ($data) {
            $store->deleteFolder($data['path']);

            return ['Folder deleted with its emails.', 'INBOX'];
        }, $account);
    }

    /** @param callable(MailStore): array{0: string, 1: string} $work */
    private function change(int $accountId, callable $work, $account): RedirectResponse
    {
        $store = null;

        try {
            $store = $this->stores->open($account);
            [$message, $open] = $work($store);
        } catch (WebmailException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } finally {
            $store?->close();
        }

        return redirect()->route('mail.index', [$accountId, 'folder' => $open])->with('success', $message);
    }
}
