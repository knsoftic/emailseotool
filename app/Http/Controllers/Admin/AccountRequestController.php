<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountRequest;
use App\Models\Plan;
use App\Services\AccountRequestReviewer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin panel: new users asked for by users with the "Account requester"
 * role. Approving creates the user and their mailbox with generated
 * passwords and emails the details to both.
 */
class AccountRequestController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status', AccountRequest::PENDING);
        if (! array_key_exists($status, AccountRequest::STATUSES) && $status !== 'all') {
            $status = AccountRequest::PENDING;
        }

        $requests = AccountRequest::query()
            ->with(['requester', 'createdUser'])
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $counts = AccountRequest::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n);

        return view('admin.account-requests.index', compact('requests', 'status', 'counts'));
    }

    public function show(AccountRequest $accountRequest, AccountRequestReviewer $reviewer): View
    {
        $accountRequest->load(['requester', 'domain', 'reviewer', 'createdUser' => fn ($query) => $query->withCount('emailAccounts'), 'emailAccount']);

        return view('admin.account-requests.show', [
            'accountRequest' => $accountRequest,
            'problems' => $accountRequest->isPending() ? $reviewer->problems($accountRequest) : [],
            'plans' => Plan::query()->orderBy('price')->orderBy('storage_limit_mb')->orderBy('name')->get(),
            'defaultPlanId' => Plan::default()?->id,
        ]);
    }

    public function approve(Request $request, AccountRequest $accountRequest, AccountRequestReviewer $reviewer): RedirectResponse
    {
        if ($accountRequest->isForMailbox()) {
            return $this->approveMailbox($request, $accountRequest, $reviewer);
        }

        $request->validate(['plan_id' => ['nullable', 'integer', 'exists:plans,id']], ['plan_id.exists' => 'This plan no longer exists.']);
        $plan = $request->filled('plan_id') ? Plan::find($request->integer('plan_id')) : null;

        $result = $reviewer->approve($accountRequest, $request->user('admin'), $plan);
        $user = $result['user'];

        $sent = array_values(array_filter([
            $result['sent_to_user'] ? $user->email : null,
            $result['sent_to_requester'] ? $accountRequest->requester?->email : null,
        ]));
        $failed = ! $result['sent_to_user'] || ($accountRequest->requester !== null && ! $result['sent_to_requester']);

        $redirect = redirect()->route('admin.account-requests.show', $accountRequest)
            ->with('success', "Approved. User {$user->name} and mailbox {$result['account']->email} were created."
                .($sent !== [] ? ' The login details were emailed to '.implode(' and ', $sent).'.' : ''));

        if ($failed) {
            // Shown once so the admin can hand them over; stored only as hashes.
            $redirect->with('warning', 'An email with the login details could not be sent (details in storage/logs/laravel.log). Give these passwords to the user yourself.')
                ->with('request_passwords', [
                    ['for' => $user->email, 'kind' => 'Login password', 'password' => $result['login_password']],
                    ['for' => $result['account']->email, 'kind' => 'Mailbox password', 'password' => $result['mailbox_password']],
                ]);
        }

        return $redirect;
    }

    /** One more mailbox for one of the requester's users; its password goes to that user only. */
    private function approveMailbox(Request $request, AccountRequest $accountRequest, AccountRequestReviewer $reviewer): RedirectResponse
    {
        $result = $reviewer->approveMailbox($accountRequest, $request->user('admin'));
        $user = $result['user'];

        $redirect = redirect()->route('admin.account-requests.show', $accountRequest)
            ->with('success', "Approved. The mailbox {$result['account']->email} was added to {$user->name}."
                .($result['sent_to_user'] ? " Its password was emailed to {$user->email}." : ''));

        if (! $result['sent_to_user']) {
            // Shown once so the admin can hand it over; stored only as a hash.
            $redirect->with('warning', 'The email with the mailbox password could not be sent (details in storage/logs/laravel.log). Give this password to the user yourself.')
                ->with('request_passwords', [
                    ['for' => $result['account']->email, 'kind' => 'Mailbox password', 'password' => $result['mailbox_password']],
                ]);
        }

        return $redirect;
    }

    public function reject(Request $request, AccountRequest $accountRequest, AccountRequestReviewer $reviewer): RedirectResponse
    {
        $data = $request->validate(['reject_reason' => ['nullable', 'string', 'max:500']]);

        $emailed = $reviewer->reject($accountRequest, $request->user('admin'), $data['reject_reason'] ?? null);

        return redirect()->route('admin.account-requests.show', $accountRequest)
            ->with('success', 'Request rejected.'.($emailed ? " {$accountRequest->requester?->name} was told by email." : ''));
    }
}
