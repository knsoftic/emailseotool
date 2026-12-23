<?php

namespace App\Services;

use App\Models\AccountRequest;
use App\Models\Admin;
use App\Models\EmailAccount;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\AccountCreated;
use App\Notifications\AccountRequestApproved;
use App\Notifications\AccountRequestRejected;
use App\Support\MailboxPassword;
use App\Support\SystemMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approves or rejects an account request. Approving creates the user and
 * their mailbox with passwords the system generates, then emails the login
 * details to the new user and to the requester.
 */
class AccountRequestReviewer
{
    public function __construct(private readonly PlanAssigner $plans) {}

    /**
     * @return array{user: User, account: EmailAccount, login_password: string, mailbox_password: string, sent_to_user: bool, sent_to_requester: bool}
     *
     * @throws ValidationException When the request was already reviewed, or the username, email or mailbox is taken now.
     */
    public function approve(AccountRequest $request, Admin $admin, ?Plan $plan): array
    {
        $loginPassword = MailboxPassword::generate(12);
        $mailboxPassword = MailboxPassword::generate();

        [$user, $account] = DB::transaction(function () use ($request, $admin, $plan, $loginPassword, $mailboxPassword) {
            $fresh = AccountRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! $fresh->isPending()) {
                throw ValidationException::withMessages(['request' => 'This request was already '.strtolower($fresh->statusLabel()).'.']);
            }

            $this->ensureStillFree($fresh);

            $user = User::create([
                'name' => $fresh->name,
                'username' => $fresh->username,
                'email' => $fresh->email,
                'phone' => $fresh->phone,
                'password' => $loginPassword,
                'is_active' => true,
                'storage_limit_mb' => config('mailserver.defaults.user_storage_mb'),
                'daily_send_limit' => config('mailserver.defaults.user_daily_send_limit'),
            ]);
            if ($plan !== null) {
                $this->plans->give($user, $plan);
                $user->refresh();
            }

            if ($user->mailboxRoom() === 0) {
                throw ValidationException::withMessages(['plan_id' => 'This plan allows no mailbox. Choose another plan.']);
            }
            $quota = min((int) config('mailserver.defaults.mailbox_quota_mb'), max(0, $user->storage_limit_mb - $user->allocatedQuotaMb()));
            if ($quota < 10) {
                throw ValidationException::withMessages(['plan_id' => 'This plan has too little storage for a mailbox. Choose another plan.']);
            }

            $account = new EmailAccount([
                'user_id' => $user->id,
                'domain_id' => $fresh->domain_id,
                'local_part' => $fresh->local_part,
                'email' => $fresh->mailbox,
                'quota_mb' => $quota,
                'is_active' => true,
                'imap_enabled' => true,
                'smtp_enabled' => true,
            ]);
            $account->setPassword($mailboxPassword)->save();

            $fresh->forceFill([
                'status' => AccountRequest::APPROVED,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'user_id' => $user->id,
                'reject_reason' => null,
            ])->save();

            return [$user, $account];
        });

        $request->refresh();

        $sentToUser = SystemMail::send($user, new AccountCreated($loginPassword, $account->email, $mailboxPassword));
        $requester = $request->requester;
        $sentToRequester = $requester !== null
            && SystemMail::send($requester, new AccountRequestApproved($user, $loginPassword, $account->email, $mailboxPassword));

        return [
            'user' => $user,
            'account' => $account,
            'login_password' => $loginPassword,
            'mailbox_password' => $mailboxPassword,
            'sent_to_user' => $sentToUser,
            'sent_to_requester' => $sentToRequester,
        ];
    }

    /** Marks the request rejected and tells the requester; returns whether that email went out. */
    public function reject(AccountRequest $request, Admin $admin, ?string $reason): bool
    {
        DB::transaction(function () use ($request, $admin, $reason) {
            $fresh = AccountRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! $fresh->isPending()) {
                throw ValidationException::withMessages(['request' => 'This request was already '.strtolower($fresh->statusLabel()).'.']);
            }

            $fresh->forceFill([
                'status' => AccountRequest::REJECTED,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'reject_reason' => filled($reason) ? trim($reason) : null,
            ])->save();
        });

        $request->refresh();
        $requester = $request->requester;

        return $requester !== null && SystemMail::send($requester, new AccountRequestRejected($request));
    }

    /**
     * Problems that stop approval now (something was taken after the request was sent).
     *
     * @return list<string>
     */
    public function problems(AccountRequest $request): array
    {
        $problems = [];

        if (User::where('username', $request->username)->exists()) {
            $problems[] = "The username \"{$request->username}\" is taken now.";
        }
        if (User::where('email', $request->email)->exists()) {
            $problems[] = "A user with the login email {$request->email} exists now.";
        }
        if (EmailAccount::where('email', $request->mailbox)->exists()) {
            $problems[] = "The mailbox {$request->mailbox} exists now.";
        }
        if ($request->domain === null || ! $request->domain->is_active) {
            $problems[] = 'The domain of the mailbox is no longer active.';
        }

        return $problems;
    }

    private function ensureStillFree(AccountRequest $request): void
    {
        $problems = $this->problems($request);

        if ($problems !== []) {
            throw ValidationException::withMessages(['request' => implode(' ', $problems).' Reject this request; the requester can send a new one.']);
        }
    }
}
