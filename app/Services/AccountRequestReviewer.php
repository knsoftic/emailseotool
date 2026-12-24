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
use App\Notifications\MailboxCreated;
use App\Notifications\MailboxRequestApproved;
use App\Support\MailboxPassword;
use App\Support\SystemMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approves or rejects an account request. Approving a new-user request
 * creates the user (who then belongs to the requester) and their mailbox
 * with passwords the system generates, then emails the login details to the
 * new user and to the requester. Approving a mailbox request adds the
 * mailbox to the user it was asked for; only that user gets its password.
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
            if ($fresh->isForMailbox()) {
                throw ValidationException::withMessages(['request' => 'This is a request for a mailbox, not for a new user.']);
            }

            $this->ensureStillFree($fresh);

            $user = new User([
                'name' => $fresh->name,
                'username' => $fresh->username,
                'email' => $fresh->email,
                'phone' => $fresh->phone,
                'password' => $loginPassword,
                'is_active' => true,
                'storage_limit_mb' => config('mailserver.defaults.user_storage_mb'),
                'daily_send_limit' => config('mailserver.defaults.user_daily_send_limit'),
            ]);
            // The requester sees them under My Users (the admin can move them later).
            $user->forceFill(['requester_id' => $fresh->requested_by])->save();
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

    /**
     * A mailbox request: adds the mailbox to the user it was asked for, with
     * a generated password emailed to that user only. The requester is told
     * that it was created, without the password.
     *
     * @return array{user: User, account: EmailAccount, mailbox_password: string, sent_to_user: bool, sent_to_requester: bool}
     *
     * @throws ValidationException When the request was already reviewed or cannot be approved now (see problems()).
     */
    public function approveMailbox(AccountRequest $request, Admin $admin): array
    {
        $mailboxPassword = MailboxPassword::generate();

        [$user, $account] = DB::transaction(function () use ($request, $admin, $mailboxPassword) {
            $fresh = AccountRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! $fresh->isPending()) {
                throw ValidationException::withMessages(['request' => 'This request was already '.strtolower($fresh->statusLabel()).'.']);
            }
            if (! $fresh->isForMailbox()) {
                throw ValidationException::withMessages(['request' => 'This is a request for a new user, not for a mailbox.']);
            }

            $user = $fresh->user_id ? User::query()->whereKey($fresh->user_id)->lockForUpdate()->first() : null;
            $problems = $this->problems($fresh);
            if ($problems !== [] || $user === null) {
                throw ValidationException::withMessages(['request' => implode(' ', $problems ?: ['The user this mailbox was for no longer exists.'])]);
            }

            $account = new EmailAccount([
                'user_id' => $user->id,
                'domain_id' => $fresh->domain_id,
                'local_part' => $fresh->local_part,
                'email' => $fresh->mailbox,
                'quota_mb' => $this->mailboxQuota($user),
                'is_active' => true,
                'imap_enabled' => true,
                'smtp_enabled' => true,
            ]);
            $account->setPassword($mailboxPassword)->save();

            $fresh->forceFill([
                'status' => AccountRequest::APPROVED,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'email_account_id' => $account->id,
                'reject_reason' => null,
            ])->save();

            return [$user, $account];
        });

        $request->refresh();

        $sentToUser = SystemMail::send($user, new MailboxCreated($account->email, $mailboxPassword, $request->requester?->name));
        $requester = $request->requester;
        $sentToRequester = $requester !== null
            && SystemMail::send($requester, new MailboxRequestApproved($user, $account->email, $sentToUser));

        return [
            'user' => $user,
            'account' => $account,
            'mailbox_password' => $mailboxPassword,
            'sent_to_user' => $sentToUser,
            'sent_to_requester' => $sentToRequester,
        ];
    }

    /** Storage a new mailbox gets: the usual size, or what the user has left if that is less. */
    private function mailboxQuota(User $user): int
    {
        return min((int) config('mailserver.defaults.mailbox_quota_mb'), max(0, $user->storage_limit_mb - $user->allocatedQuotaMb()));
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
        if ($request->isForMailbox()) {
            return $this->mailboxProblems($request);
        }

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

    /**
     * @return list<string>
     */
    private function mailboxProblems(AccountRequest $request): array
    {
        $user = $request->user_id ? User::find($request->user_id) : null;
        if ($user === null) {
            return ['The user this mailbox was for no longer exists.'];
        }

        $problems = [];

        if (EmailAccount::where('email', $request->mailbox)->exists()) {
            $problems[] = "The mailbox {$request->mailbox} exists now.";
        }
        if ($request->domain === null || ! $request->domain->is_active) {
            $problems[] = 'The domain of the mailbox is no longer active.';
        }
        if ($user->mailboxRoom() === 0) {
            $problems[] = "{$user->name} already has all the mailboxes their plan allows ({$user->mailbox_limit}). Give them a bigger plan or a higher mailbox limit first (Users > {$user->name}).";
        } elseif ($this->mailboxQuota($user) < 10) {
            $problems[] = "{$user->name} has too little storage left for another mailbox. Give them more storage first (Users > {$user->name}).";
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
