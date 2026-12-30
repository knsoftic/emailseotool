@extends('layouts.user')

@section('title', 'Ask for a Mailbox')

@section('content')
    <div class="page-header">
        <div>
            <h1>Ask for a mailbox</h1>
            <p>For {{ $member->name }}@can('team.email') ({{ $member->email }})@endcan. The administrator reviews it first.</p>
        </div>
        <a href="{{ route('my-users.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>

    <div class="alert alert-info d-flex gap-2" style="max-width: 820px">
        <i class="bi bi-key"></i>
        <div>
            You do not choose a password. When the administrator approves it, the system makes the mailbox password and emails it to {{ auth()->user()->may('team.email') ? $member->email : $member->name }}.
            @can('team.mailboxes')
                {{ $member->name }} has {{ $member->email_accounts_count }} {{ \Illuminate\Support\Str::plural('mailbox', $member->email_accounts_count) }}{{ $member->mailbox_limit === null ? '' : ' of '.$member->mailbox_limit.' allowed' }}.
            @endcan
        </div>
    </div>

    @if (auth()->user()->may('team.mailboxes') && $member->mailbox_limit !== null && $member->email_accounts_count >= $member->mailbox_limit)
        <div class="alert alert-warning d-flex gap-2" style="max-width: 820px">
            <i class="bi bi-exclamation-triangle"></i>
            <div>{{ $member->name }} already has all the mailboxes their plan allows. You can still ask; the administrator has to raise their limit before approving it.</div>
        </div>
    @endif

    @if ($domains->isEmpty())
        <div class="card" style="max-width: 820px">
            <div class="empty-state">
                <i class="bi bi-globe2"></i>
                There is no domain you may ask for mailboxes on yet. Ask the administrator.
            </div>
        </div>
    @else
        <div class="card" style="max-width: 820px">
            <div class="card-body p-4">
                <form method="POST" action="{{ route('my-users.mailbox.store', $member) }}">
                    @csrf

                    <label for="local_part" class="form-label">Mailbox</label>
                    <div class="input-group has-validation">
                        <input id="local_part" type="text" name="local_part" value="{{ old('local_part') }}" maxlength="64" required autocomplete="off" placeholder="{{ \Illuminate\Support\Str::before($member->username, '.') ?: 'sales' }}"
                               @class(['form-control', 'is-invalid' => $errors->has('local_part') || $errors->has('domain_id')])>
                        <span class="input-group-text">@</span>
                        <select name="domain_id" aria-label="Domain" @class(['form-select', 'is-invalid' => $errors->has('domain_id')]) style="max-width: 45%" required>
                            @foreach ($domains as $domain)
                                <option value="{{ $domain->id }}" @selected((int) old('domain_id') === $domain->id)>{{ $domain->name }}</option>
                            @endforeach
                        </select>
                        @error('local_part') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        @error('domain_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="form-text">The new email address for {{ $member->name }}, e.g. {{ 'sales@'.$domains->first()->name }}.</div>

                    <label for="note" class="form-label mt-3">Note for the administrator <span class="text-body-secondary">(optional)</span></label>
                    <textarea id="note" name="note" rows="2" maxlength="500" @class(['form-control', 'is-invalid' => $errors->has('note')])>{{ old('note') }}</textarea>
                    @error('note') <div class="invalid-feedback">{{ $message }}</div> @enderror

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-send me-1"></i> Send for approval</button>
                        <a href="{{ route('my-users.index') }}" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endsection
