@extends('layouts.user')

@section('title', 'Account Requests')

@section('content')
    <div class="page-header">
        <div>
            <h1>Account Requests</h1>
            <p>
                @can('users.request')
                    Ask for a new user with a mailbox. Once the administrator approves it, the system makes the passwords and emails the login details to you and to the new user.
                @endcan
                @can('mailboxes.request')
                    To ask for another mailbox for one of your users, use <a href="{{ route('my-users.index') }}">My Users</a>.
                @endcan
            </p>
        </div>
        @can('users.request')
            <a href="{{ route('account-requests.create') }}" class="btn btn-primary">
                <i class="bi bi-person-plus me-1"></i> New request
            </a>
        @endcan
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Request</th>
                        <th>Mailbox</th>
                        <th>Status</th>
                        <th>Sent</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($requests as $item)
                        <tr>
                            <td>
                                @if ($item->isForMailbox())
                                    <div class="small text-body-secondary"><i class="bi bi-envelope-plus"></i> Mailbox for</div>
                                @endif
                                <div class="fw-semibold text-break">{{ $item->name }}</div>
                                <div class="small text-body-secondary text-break">{{ '@'.$item->username }}@if (! $item->isForMailbox() || auth()->user()->may('team.email')) · {{ $item->email }}@endif</div>
                            </td>
                            <td class="text-break">{{ $item->mailbox }}</td>
                            <td>
                                @include('partials.account-request-status', ['status' => $item->status])
                                @if ($item->status === \App\Models\AccountRequest::REJECTED && $item->reject_reason)
                                    <div class="small text-body-secondary mt-1 text-break">{{ $item->reject_reason }}</div>
                                @elseif ($item->status === \App\Models\AccountRequest::APPROVED)
                                    <div class="small text-body-secondary mt-1">{{ $item->isForMailbox() ? 'Password emailed to them' : 'Login details emailed' }}</div>
                                @endif
                            </td>
                            <td class="text-nowrap small text-body-secondary">
                                {{ auth()->user()->localTime($item->created_at)->format('d M Y, H:i') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">
                                <div class="empty-state">
                                    <i class="bi bi-person-plus"></i>
                                    No requests yet.
                                    @can('users.request')
                                        Use <strong>New request</strong> to ask for a user with a mailbox.
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($requests->hasPages())
        <div class="mt-3">{{ $requests->links() }}</div>
    @endif
@endsection
