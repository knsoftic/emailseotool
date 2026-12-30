@extends('layouts.admin')

@section('title', 'Account Requests')

@section('content')
    <div class="page-header">
        <div>
            <h1>Account Requests</h1>
            <p>New users with a mailbox, and more mailboxes for their users, asked for by teachers. Approving creates them with generated passwords and emails the details.</p>
        </div>
    </div>

    <ul class="nav nav-pills gap-1 mb-3">
        @foreach (\App\Models\AccountRequest::STATUSES + ['all' => 'All'] as $key => $label)
            <li class="nav-item">
                <a href="{{ route('admin.account-requests.index', ['status' => $key]) }}" @class(['nav-link', 'active' => $status === $key])>
                    {{ $label }}
                    <span class="badge rounded-pill text-bg-light ms-1">{{ $key === 'all' ? $counts->sum() : ($counts[$key] ?? 0) }}</span>
                </a>
            </li>
        @endforeach
    </ul>

    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Request</th>
                        <th>Mailbox</th>
                        <th>Asked by</th>
                        <th>Status</th>
                        <th>Sent</th>
                        <th class="text-end">Open</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($requests as $item)
                        <tr>
                            <td>
                                <div class="small text-body-secondary">
                                    @if ($item->isForMailbox())
                                        <i class="bi bi-envelope-plus"></i> Mailbox for
                                    @else
                                        <i class="bi bi-person-plus"></i> New user
                                    @endif
                                </div>
                                <a href="{{ route('admin.account-requests.show', $item) }}" class="fw-semibold text-body text-decoration-none text-break">{{ $item->name }}</a>
                                <div class="small text-body-secondary text-break">{{ '@'.$item->username }} · {{ $item->email }}</div>
                            </td>
                            <td class="text-break">{{ $item->mailbox }}</td>
                            <td>
                                @if ($item->requester)
                                    <a href="{{ route('admin.users.show', $item->requester) }}" class="text-decoration-none">{{ $item->requester->name }}</a>
                                @else
                                    <span class="text-body-secondary">Deleted user</span>
                                @endif
                            </td>
                            <td>@include('partials.account-request-status', ['status' => $item->status])</td>
                            <td class="text-nowrap small text-body-secondary">{{ \App\Support\Format::local($item->created_at)->format('d M Y, H:i') }}</td>
                            <td class="text-end">
                                <a href="{{ route('admin.account-requests.show', $item) }}" class="btn btn-sm {{ $item->isPending() ? 'btn-primary' : 'btn-outline-secondary' }}">
                                    {{ $item->isPending() ? 'Review' : 'View' }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <i class="bi bi-person-plus"></i>
                                    {{ $status === \App\Models\AccountRequest::PENDING ? 'No requests are waiting.' : 'No requests here.' }}
                                    <div class="small mt-1">To let a user send requests, open the user and give them a role that allows it, such as "Teacher" (see <a href="{{ route('admin.roles.index') }}">Roles</a>).</div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($requests->hasPages())
            <div class="card-body border-top">{{ $requests->links() }}</div>
        @endif
    </div>
@endsection
