@extends('layouts.admin')

@section('title', 'Edit Mailbox')

@section('content')
    <div class="page-header">
        <div>
            <h1>{{ $account->email }}</h1>
            <p>
                Owner: <a href="{{ route('admin.users.show', $account->user) }}">{{ $account->user->name }}</a>
                · Created {{ \App\Support\Format::local($account->created_at)->format('d M Y') }}
            </p>
        </div>
        <div class="d-flex gap-2">
            @include('admin.email-accounts._actions', ['account' => $account, 'from' => 'list', 'showEdit' => false])
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-body p-4">
                    <form method="POST" action="{{ route('admin.email-accounts.update', $account) }}">
                        @csrf
                        @method('PUT')

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="quota_mb" class="form-label">Storage quota</label>
                                <div class="input-group has-validation">
                                    <input id="quota_mb" type="number" name="quota_mb" min="10" step="1" value="{{ old('quota_mb', $account->quota_mb) }}"
                                           @class(['form-control', 'is-invalid' => $errors->has('quota_mb')]) required>
                                    <span class="input-group-text">MB</span>
                                    @error('quota_mb') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="form-text">
                                    Up to {{ number_format($freeQuota) }} MB for this mailbox
                                    ({{ $account->user->name }}'s limit is {{ \App\Support\Format::megabytes($account->user->storage_limit_mb) }}).
                                </div>
                            </div>

                            @include('admin.email-accounts._flags')
                        </div>

                        <hr class="my-4">

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">Save changes</button>
                            <a href="{{ route('admin.email-accounts.index') }}" class="btn btn-outline-secondary">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card">
                <div class="card-header">Mailbox</div>
                <div class="card-body">
                    @include('partials.mailbox-usage', ['account' => $account])
                    <dl class="row small mt-3 mb-0">
                        <dt class="col-5 fw-normal text-body-secondary">Domain</dt>
                        <dd class="col-7"><a href="{{ route('admin.domains.show', $account->domain) }}">{{ $account->domain->name }}</a></dd>
                        <dt class="col-5 fw-normal text-body-secondary">IMAP server</dt>
                        <dd class="col-7 text-break">{{ $account->domain->mail_host }}:993</dd>
                        <dt class="col-5 fw-normal text-body-secondary">SMTP server</dt>
                        <dd class="col-7 text-break">{{ $account->domain->mail_host }}:587</dd>
                        <dt class="col-5 fw-normal text-body-secondary">Last sync</dt>
                        <dd class="col-7 mb-0">{{ $account->last_synced_at?->diffForHumans() ?? 'Never' }}</dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>
@endsection
