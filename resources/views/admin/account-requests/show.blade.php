@extends('layouts.admin')

@section('title', 'Account Request')

@section('content')
    @php
        $forMailbox = $accountRequest->isForMailbox();
        $target = $accountRequest->createdUser;
    @endphp
    <div class="page-header">
        <div>
            <h1 class="d-flex flex-wrap align-items-center gap-2">{{ $forMailbox ? 'Mailbox for '.$accountRequest->name : $accountRequest->name }} @include('partials.account-request-status', ['status' => $accountRequest->status])</h1>
            <p>{{ $forMailbox ? 'Mailbox request' : 'Account request' }} #{{ $accountRequest->id }}, sent {{ \App\Support\Format::local($accountRequest->created_at)->format('d M Y, H:i') }}</p>
        </div>
        <a href="{{ route('admin.account-requests.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> All requests</a>
    </div>

    @if ($passwords = session('request_passwords'))
        <div class="alert alert-info border-info-subtle" role="alert">
            @foreach ($passwords as $item)
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <i class="bi bi-key-fill"></i>
                    <strong>{{ $item['kind'] }} for {{ $item['for'] }}:</strong>
                    <code class="fs-6 px-2 py-1 rounded bg-body user-select-all">{{ $item['password'] }}</code>
                    <x-copy-button :value="$item['password']" />
                </div>
            @endforeach
            <div class="small mt-2"><i class="bi bi-exclamation-triangle"></i> Shown only once and stored only as a hash. Give them to the user safely.</div>
        </div>
    @endif

    @error('request')
        <div class="alert alert-danger d-flex gap-2"><i class="bi bi-exclamation-triangle-fill"></i><div>{{ $message }}</div></div>
    @enderror

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header">{{ $forMailbox ? 'Requested mailbox' : 'Requested account' }}</div>
                <div class="card-body">
                    <dl class="row small mb-0">
                        @if ($forMailbox)
                            <dt class="col-sm-4 fw-normal text-body-secondary">For user</dt>
                            <dd class="col-sm-8 text-break">
                                @if ($target)
                                    <a href="{{ route('admin.users.show', $target) }}">{{ $target->name }}</a>
                                    <span class="text-body-secondary">({{ $target->email }})</span>
                                    <div class="text-body-secondary">
                                        Has {{ $target->email_accounts_count }} {{ \Illuminate\Support\Str::plural('mailbox', $target->email_accounts_count) }}{{ $target->mailbox_limit === null ? '' : ' of '.$target->mailbox_limit.' allowed' }}
                                    </div>
                                @else
                                    {{ $accountRequest->name }} <span class="text-body-secondary">(deleted user)</span>
                                @endif
                            </dd>
                            <dt class="col-sm-4 fw-normal text-body-secondary">Mailbox</dt>
                            <dd class="col-sm-8 text-break">{{ $accountRequest->mailbox }}</dd>
                        @else
                        <dt class="col-sm-4 fw-normal text-body-secondary">Full name</dt>
                        <dd class="col-sm-8 text-break">{{ $accountRequest->name }}</dd>
                        <dt class="col-sm-4 fw-normal text-body-secondary">Username</dt>
                        <dd class="col-sm-8 text-break">{{ $accountRequest->username }}</dd>
                        <dt class="col-sm-4 fw-normal text-body-secondary">Login email</dt>
                        <dd class="col-sm-8 text-break">{{ $accountRequest->email }}</dd>
                        <dt class="col-sm-4 fw-normal text-body-secondary">Phone</dt>
                        <dd class="col-sm-8">{{ $accountRequest->phone ?: '—' }}</dd>
                        <dt class="col-sm-4 fw-normal text-body-secondary">Mailbox</dt>
                        <dd class="col-sm-8 text-break">{{ $accountRequest->mailbox }}</dd>
                        @endif
                        <dt class="col-sm-4 fw-normal text-body-secondary">Note</dt>
                        <dd class="col-sm-8 text-break">{{ $accountRequest->note ?: '—' }}</dd>
                        <dt class="col-sm-4 fw-normal text-body-secondary">Asked by</dt>
                        <dd class="col-sm-8 text-break">
                            @if ($accountRequest->requester)
                                <a href="{{ route('admin.users.show', $accountRequest->requester) }}">{{ $accountRequest->requester->name }}</a>
                                <span class="text-body-secondary">({{ $accountRequest->requester->email }})</span>
                            @else
                                <span class="text-body-secondary">Deleted user</span>
                            @endif
                        </dd>
                        @unless ($accountRequest->isPending())
                            <dt class="col-sm-4 fw-normal text-body-secondary">{{ $accountRequest->statusLabel() }}</dt>
                            <dd class="col-sm-8">
                                {{ $accountRequest->reviewed_at ? \App\Support\Format::local($accountRequest->reviewed_at)->format('d M Y, H:i') : '—' }}
                                @if ($accountRequest->reviewer) <span class="text-body-secondary">by {{ $accountRequest->reviewer->name }}</span> @endif
                            </dd>
                            @if ($accountRequest->reject_reason)
                                <dt class="col-sm-4 fw-normal text-body-secondary">Reason</dt>
                                <dd class="col-sm-8 text-break">{{ $accountRequest->reject_reason }}</dd>
                            @endif
                            @if ($forMailbox && $accountRequest->emailAccount)
                                <dt class="col-sm-4 fw-normal text-body-secondary">Created mailbox</dt>
                                <dd class="col-sm-8 mb-0"><a href="{{ route('admin.email-accounts.edit', $accountRequest->emailAccount) }}">{{ $accountRequest->emailAccount->email }}</a></dd>
                            @elseif (! $forMailbox && $accountRequest->createdUser)
                                <dt class="col-sm-4 fw-normal text-body-secondary">Created user</dt>
                                <dd class="col-sm-8 mb-0"><a href="{{ route('admin.users.show', $accountRequest->createdUser) }}">{{ $accountRequest->createdUser->name }}</a></dd>
                            @endif
                        @endunless
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            @if ($accountRequest->isPending())
                @if ($problems)
                    <div class="alert alert-warning">
                        <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle me-1"></i> This request cannot be approved now</div>
                        <ul class="mb-0 ps-3">
                            @foreach ($problems as $problem)
                                <li>{{ $problem }}</li>
                            @endforeach
                        </ul>
                        <div class="small mt-1">{{ $forMailbox && $target ? 'Fix this first (for example give them a bigger plan), or reject it.' : 'Reject it; the requester can send a new one.' }}</div>
                    </div>
                @elseif ($forMailbox)
                    <div class="card mb-3">
                        <div class="card-header">Approve</div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('admin.account-requests.approve', $accountRequest) }}"
                                  data-confirm="Create the mailbox {{ $accountRequest->mailbox }} for {{ $accountRequest->name }} and email them its password?">
                                @csrf
                                <p class="small text-body-secondary">The system makes the mailbox password and emails it to {{ $accountRequest->email }} only. The requester is told it was created.</p>
                                <button type="submit" class="btn btn-success w-100"><i class="bi bi-check-circle me-1"></i> Approve and create mailbox</button>
                            </form>
                        </div>
                    </div>
                @else
                    <div class="card mb-3">
                        <div class="card-header">Approve</div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('admin.account-requests.approve', $accountRequest) }}"
                                  data-confirm="Create the user {{ $accountRequest->username }} and the mailbox {{ $accountRequest->mailbox }}, and email the login details?">
                                @csrf
                                <label for="plan_id" class="form-label">Plan</label>
                                <select id="plan_id" name="plan_id" @class(['form-select', 'is-invalid' => $errors->has('plan_id')])>
                                    <option value="">No plan (default limits)</option>
                                    @foreach ($plans as $plan)
                                        <option value="{{ $plan->id }}" @selected((int) old('plan_id', $defaultPlanId) === $plan->id)>{{ $plan->name }} — {{ $plan->priceLabel() }}</option>
                                    @endforeach
                                </select>
                                @error('plan_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                <div class="form-text mb-3">The system makes the login password and the mailbox password and emails them to {{ $accountRequest->email }} and to the requester.</div>
                                <button type="submit" class="btn btn-success w-100"><i class="bi bi-check-circle me-1"></i> Approve and create</button>
                            </form>
                        </div>
                    </div>
                @endif

                <div class="card">
                    <div class="card-header">Reject</div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('admin.account-requests.reject', $accountRequest) }}"
                              data-confirm="Reject this request? The requester is told by email.">
                            @csrf
                            <label for="reject_reason" class="form-label">Reason <span class="text-body-secondary">(optional, sent to the requester)</span></label>
                            <textarea id="reject_reason" name="reject_reason" rows="2" maxlength="500" @class(['form-control mb-3', 'is-invalid' => $errors->has('reject_reason')])>{{ old('reject_reason') }}</textarea>
                            <button type="submit" class="btn btn-outline-danger w-100"><i class="bi bi-x-circle me-1"></i> Reject</button>
                        </form>
                    </div>
                </div>
            @else
                <div class="card">
                    <div class="card-body text-body-secondary small">
                        This request was {{ strtolower($accountRequest->statusLabel()) }}. Nothing more to do.
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
