@extends('layouts.user')

@section('title', 'My Users')

@section('content')
    <div class="page-header">
        <div>
            <h1>My Users</h1>
            <p>The users who belong to you. Share your templates with them, or ask for another mailbox for one of them; the administrator approves each mailbox.</p>
        </div>
        <a href="{{ route('account-requests.create') }}" class="btn btn-primary">
            <i class="bi bi-person-plus me-1"></i> Ask for a new user
        </a>
    </div>

    <div class="card mb-3">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Mailboxes</th>
                        <th>Status</th>
                        <th class="text-end"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($members as $member)
                        <tr>
                            <td>
                                <div class="fw-semibold text-break">{{ $member->name }}</div>
                                <div class="small text-body-secondary text-break">{{ '@'.$member->username }} · {{ $member->email }}</div>
                            </td>
                            <td class="small">
                                @forelse ($member->emailAccounts as $account)
                                    <div class="text-break">
                                        {{ $account->email }}
                                        @unless ($account->is_active)
                                            <span class="badge text-bg-secondary ms-1">Off</span>
                                        @endunless
                                    </div>
                                @empty
                                    @unless ($pendingMailboxes->has($member->id))
                                        <span class="text-body-secondary">None</span>
                                    @endunless
                                @endforelse
                                @foreach ($pendingMailboxes->get($member->id, collect()) as $waiting)
                                    <div class="text-warning-emphasis text-break" title="Waiting for the administrator">
                                        <i class="bi bi-hourglass-split"></i> {{ $waiting->mailbox }} <span class="text-body-secondary">(waiting)</span>
                                    </div>
                                @endforeach
                            </td>
                            <td><x-status-badge :status="$member->status()" /></td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('my-users.mailbox.create', $member) }}" class="btn btn-sm btn-outline-primary">
                                    <i class="bi bi-envelope-plus me-1"></i> Ask for a mailbox
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">
                                <div class="empty-state">
                                    <i class="bi bi-people"></i>
                                    No users yet. When the administrator approves a user you asked for, they appear here.
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($members->isNotEmpty())
        <div class="card" id="share" style="max-width: 820px">
            <div class="card-header fw-semibold"><i class="bi bi-share me-1"></i> Share a template</div>
            <div class="card-body">
                @if ($templates->isEmpty())
                    <p class="text-body-secondary mb-0">
                        You have no templates yet. <a href="{{ route('marketing.templates.create') }}">Write a template</a> first, then share it here.
                    </p>
                @else
                    <form method="POST" action="{{ route('my-users.templates.share') }}">
                        @csrf

                        <label for="share-template" class="form-label">Template</label>
                        <select id="share-template" name="template_id" required style="max-width: 420px"
                                @class(['form-select', 'is-invalid' => $errors->share->has('template_id')])>
                            <option value="">Choose one of your templates</option>
                            @foreach ($templates as $template)
                                <option value="{{ $template->id }}" @selected((int) old('template_id') === $template->id)>{{ $template->name }}</option>
                            @endforeach
                        </select>
                        @if ($errors->share->has('template_id'))
                            <div class="invalid-feedback">{{ $errors->share->first('template_id') }}</div>
                        @endif

                        <fieldset class="mt-3">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <legend class="form-label fs-6 mb-0 w-auto float-none">Share with</legend>
                                <button type="button" class="btn btn-link btn-sm p-0" data-tick-all="share-users">Tick all</button>
                            </div>
                            <div id="share-users" class="tick-list">
                                @foreach ($members as $member)
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="user_ids[]" value="{{ $member->id }}" id="share-user-{{ $member->id }}"
                                               @checked(in_array($member->id, array_map('intval', (array) old('user_ids', [])), true))>
                                        <label class="form-check-label text-break" for="share-user-{{ $member->id }}">
                                            {{ $member->name }} <span class="small text-body-secondary">{{ $member->email }}</span>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                            @if ($errors->share->has('user_ids') || $errors->share->has('user_ids.*'))
                                <div class="text-danger small mt-1">{{ $errors->share->first('user_ids') ?: $errors->share->first('user_ids.*') }}</div>
                            @endif
                        </fieldset>

                        <div class="form-text">Each user gets their own copy under Templates and can change it. Sharing the same template again replaces the copy they got from it before.</div>

                        <button type="submit" class="btn btn-primary mt-3"><i class="bi bi-share me-1"></i> Share</button>
                    </form>
                @endif
            </div>
        </div>
    @endif
@endsection
