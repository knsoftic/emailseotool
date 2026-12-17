<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\EmailAccount;
use App\Services\UserUsage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * User panel: the user's own mailboxes, their connection settings for mail apps,
 * and changing a mailbox password. Other users' mailboxes are never reachable.
 */
class EmailAccountController extends Controller
{
    public function index(Request $request): View
    {
        $accounts = $request->user()->emailAccounts()->with('domain')->orderBy('email')->get();

        return view('user.email-accounts.index', compact('accounts'));
    }

    public function show(Request $request, int $emailAccount): View
    {
        $account = $this->find($request, $emailAccount);
        $usage = UserUsage::for($request->user());

        return view('user.email-accounts.show', [
            'account' => $account,
            'sentTotal' => $usage->sent([$account->id]),
            'receivedTotal' => $usage->received([$account->id]),
            'sentToday' => $usage->sent([$account->id], true),
        ]);
    }

    public function updatePassword(Request $request, int $emailAccount): RedirectResponse
    {
        $account = $this->find($request, $emailAccount);

        $data = $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'string', 'min:10', 'max:128', 'confirmed'],
        ], [
            'current_password.current_password' => 'Your account login password is not correct.',
        ]);

        $account->setPassword($data['password'])->save();

        return redirect()->route('email-accounts.show', $account->id)
            ->with('success', "Password changed for {$account->email}. Update it in your mail apps too.");
    }

    /** Only the logged-in user's mailboxes: anything else is a 404. */
    private function find(Request $request, int $id): EmailAccount
    {
        return $request->user()->emailAccounts()->with('domain')->findOrFail($id);
    }
}
