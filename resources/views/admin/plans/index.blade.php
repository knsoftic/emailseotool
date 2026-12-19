@extends('layouts.admin')

@section('title', 'Plans')

@section('content')
    <div class="page-header">
        <div>
            <h1>Plans</h1>
            <p>Each plan sets a user's storage, daily sending limit and how long the account runs. Give a plan, or renew it, on the user's page.</p>
        </div>
        <a href="{{ route('admin.plans.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i> New plan
        </a>
    </div>

    <div class="card">
        @if ($plans->isEmpty())
            <div class="empty-state">
                <i class="bi bi-box-seam"></i>
                No plans yet. Create the first one, for example "Basic": 2 GB, 100 emails a day, 30 days.
            </div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Plan</th>
                            <th>Storage</th>
                            <th>Emails a day</th>
                            <th>Length</th>
                            <th>Users</th>
                            <th class="text-end"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($plans as $plan)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.plans.edit', $plan) }}" class="fw-semibold text-body text-decoration-none">{{ $plan->name }}</a>
                                    @if ($plan->description)
                                        <div class="small text-body-secondary">{{ $plan->description }}</div>
                                    @endif
                                </td>
                                <td class="text-nowrap">{{ \App\Support\Format::megabytes($plan->storage_limit_mb) }}</td>
                                <td class="text-nowrap">{{ number_format($plan->daily_send_limit) }}</td>
                                <td class="text-nowrap">{{ $plan->durationLabel() }}</td>
                                <td class="text-nowrap">{{ number_format($plan->users_count) }}</td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('admin.plans.edit', $plan) }}" class="btn btn-sm btn-outline-secondary" title="Edit {{ $plan->name }}">
                                        <i class="bi bi-pencil"></i><span class="visually-hidden">Edit {{ $plan->name }}</span>
                                    </a>
                                    <form method="POST" action="{{ route('admin.plans.destroy', $plan) }}" class="d-inline"
                                          data-confirm="Delete the plan &quot;{{ $plan->name }}&quot;?{{ $plan->users_count ? ' Its '.$plan->users_count.' '.\Illuminate\Support\Str::plural('user', $plan->users_count).' keep their limits and end date.' : '' }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete {{ $plan->name }}">
                                            <i class="bi bi-trash"></i><span class="visually-hidden">Delete {{ $plan->name }}</span>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
