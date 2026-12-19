@extends('layouts.admin')

@section('title', 'Create Mailbox')

@section('content')
    <div class="page-header">
        <div>
            <h1>Create Mailbox</h1>
            <p>Leave the password empty to generate a secure one. It is shown once after saving.</p>
        </div>
    </div>

    @include('admin.email-accounts._server-note')

    <div class="card" style="max-width: 820px">
        <div class="card-body p-4">
            <form method="POST" action="{{ route('admin.email-accounts.store') }}">
                @csrf
                <input type="hidden" name="from_user" value="{{ $fromUser ? 1 : 0 }}">

                <div class="row g-3">
                    <div class="col-12">
                        <label for="user_id" class="form-label">Owner (user)</label>
                        <select id="user_id" name="user_id" data-quota-user @class(['form-select', 'is-invalid' => $errors->has('user_id')]) required>
                            <option value="">Choose a user…</option>
                            @foreach ($users as $user)
                                @php($free = max(0, $user->storage_limit_mb - (int) $user->email_accounts_sum_quota_mb))
                                <option value="{{ $user->id }}" data-free="{{ $free }}" data-limit="{{ $user->storage_limit_mb }}"
                                        @selected((int) old('user_id', $account->user_id) === $user->id)>
                                    {{ $user->name }} ({{ $user->username }}) — {{ \App\Support\Format::megabytes($free) }} free{{ $user->mailbox_limit !== null && $user->email_accounts_count >= $user->mailbox_limit ? ' · mailbox limit reached' : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('user_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-12">
                        <label for="local_part" class="form-label">Email address</label>
                        <div class="input-group has-validation">
                            <input id="local_part" type="text" name="local_part" value="{{ old('local_part', $account->local_part) }}" placeholder="usman"
                                   @class(['form-control', 'is-invalid' => $errors->has('local_part') || $errors->has('domain_id')]) required autocomplete="off">
                            <span class="input-group-text">@</span>
                            <select name="domain_id" aria-label="Domain" @class(['form-select', 'is-invalid' => $errors->has('domain_id')]) style="max-width: 45%" required>
                                @foreach ($domains as $domain)
                                    <option value="{{ $domain->id }}" @selected((int) old('domain_id', $account->domain_id) === $domain->id)>{{ $domain->name }}</option>
                                @endforeach
                            </select>
                            @error('local_part') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            @error('domain_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="password" class="form-label">Password <span class="text-body-secondary">(optional)</span></label>
                        <input id="password" type="password" name="password" autocomplete="new-password"
                               @class(['form-control', 'is-invalid' => $errors->has('password')])>
                        @error('password')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @else
                            <div class="form-text">Empty = generate a strong password. Typed: at least 10 characters.</div>
                        @enderror
                    </div>

                    <div class="col-md-6">
                        <label for="password_confirmation" class="form-label">Confirm password</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" autocomplete="new-password">
                    </div>

                    <div class="col-md-6">
                        <label for="quota_mb" class="form-label">Storage quota</label>
                        <div class="input-group has-validation">
                            <input id="quota_mb" type="number" name="quota_mb" min="10" step="1" value="{{ old('quota_mb', $account->quota_mb) }}"
                                   @class(['form-control', 'is-invalid' => $errors->has('quota_mb')]) required>
                            <span class="input-group-text">MB</span>
                            @error('quota_mb') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-text" data-quota-hint>1024 MB = 1 GB. All mailboxes of a user share the user's storage limit.</div>
                    </div>

                    @include('admin.email-accounts._flags')
                </div>

                <hr class="my-4">

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Create mailbox</button>
                    <a href="{{ url()->previous() === url()->current() ? route('admin.email-accounts.index') : url()->previous() }}" class="btn btn-outline-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
@endsection
