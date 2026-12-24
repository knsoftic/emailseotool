@extends('layouts.user')

@section('title', 'New Account Request')

@section('content')
    <div class="page-header">
        <div>
            <h1>New Account Request</h1>
            <p>Ask for a new user with a mailbox. The administrator reviews it first.</p>
        </div>
        <a href="{{ route('account-requests.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>

    <div class="alert alert-info d-flex gap-2" style="max-width: 820px">
        <i class="bi bi-key"></i>
        <div>You do not choose a password. When the administrator approves the request, the system makes the login password and the mailbox password and emails them to you and to the new user's email below.</div>
    </div>

    @if ($domains->isEmpty())
        <div class="card" style="max-width: 820px">
            <div class="empty-state">
                <i class="bi bi-globe2"></i>
                There is no active domain for mailboxes yet. Ask the administrator to add one.
            </div>
        </div>
    @else
        <div class="card" style="max-width: 820px">
            <div class="card-body p-4">
                <form method="POST" action="{{ route('account-requests.store') }}">
                    @csrf

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="name" class="form-label">Full name</label>
                            <input id="name" type="text" name="name" value="{{ old('name') }}" maxlength="255" required autocomplete="off"
                                   @class(['form-control', 'is-invalid' => $errors->has('name')])>
                            @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6">
                            <label for="username" class="form-label">Username</label>
                            <input id="username" type="text" name="username" value="{{ old('username') }}" maxlength="50" required autocomplete="off" placeholder="usman"
                                   @class(['form-control', 'is-invalid' => $errors->has('username')])>
                            @error('username')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @else
                                <div class="form-text">Lowercase letters, digits, dots, hyphens or underscores.</div>
                            @enderror
                        </div>

                        <div class="col-md-6">
                            <label for="email" class="form-label">New user's email</label>
                            <input id="email" type="email" name="email" value="{{ old('email') }}" maxlength="255" required autocomplete="off" placeholder="name@gmail.com"
                                   @class(['form-control', 'is-invalid' => $errors->has('email')])>
                            @error('email')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @else
                                <div class="form-text">Their login email. The login details are sent here.</div>
                            @enderror
                        </div>

                        <div class="col-md-6">
                            <label for="phone" class="form-label">Phone <span class="text-body-secondary">(optional)</span></label>
                            <input id="phone" type="text" name="phone" value="{{ old('phone') }}" maxlength="30" autocomplete="off" placeholder="+92 300 1234567"
                                   @class(['form-control', 'is-invalid' => $errors->has('phone')])>
                            @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-12">
                            <label for="local_part" class="form-label">Mailbox</label>
                            <div class="input-group has-validation">
                                <input id="local_part" type="text" name="local_part" value="{{ old('local_part') }}" maxlength="64" required autocomplete="off" placeholder="usman"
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
                            <div class="form-text">The email address the new user gets here, e.g. {{ 'usman@'.$domains->first()->name }}.</div>
                        </div>

                        <div class="col-12">
                            <label for="note" class="form-label">Note for the administrator <span class="text-body-secondary">(optional)</span></label>
                            <textarea id="note" name="note" rows="2" maxlength="500" @class(['form-control', 'is-invalid' => $errors->has('note')])>{{ old('note') }}</textarea>
                            @error('note') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-send me-1"></i> Send for approval</button>
                        <a href="{{ route('account-requests.index') }}" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endsection
