@extends('layouts.admin')

@section('title', $user->name.' · Contacts')

@php($currency = config('marketing.currency_symbol', '$'))

@section('content')
    @include('admin.users._marketing-header', ['title' => 'Contacts'])

    <div class="card">
        <div class="card-body border-bottom">
            <form method="GET" action="{{ route('admin.users.contacts', $user) }}" class="row g-2 align-items-center">
                <div class="col-md-6 col-lg-5">
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="search" name="search" value="{{ $search }}" class="form-control" placeholder="Web name, link, email or niche" maxlength="100">
                    </div>
                </div>
                <div class="col-sm-6 col-md-3 col-lg-2">
                    <select name="status" class="form-select" aria-label="Status">
                        <option value="">All ({{ number_format($counts->sum()) }})</option>
                        @foreach (\App\Models\Contact::STATUSES as $status)
                            <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }} ({{ number_format($counts[$status] ?? 0) }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-outline-secondary">Filter</button>
                    @if ($search !== '' || request('status'))
                        <a href="{{ route('admin.users.contacts', $user) }}" class="btn btn-link text-body-secondary">Clear</a>
                    @endif
                </div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Website</th>
                        <th>Niche / type</th>
                        <th class="text-end">DA</th>
                        <th class="text-end">DR</th>
                        <th class="text-end">SS</th>
                        <th class="text-end">Price</th>
                        <th>Status</th>
                        <th>Added</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($contacts as $contact)
                        <tr>
                            <td class="text-break" style="min-width: 200px">
                                <a href="{{ $contact->website }}" target="_blank" rel="noopener noreferrer nofollow" class="fw-semibold text-decoration-none">{{ $contact->displayName() }} <i class="bi bi-box-arrow-up-right small"></i></a>
                                @if ($contact->site_name)
                                    <div class="small text-body-secondary">{{ $contact->domain }}</div>
                                @endif
                                <div class="small text-body-secondary">
                                    @forelse ($contact->emails as $email)
                                        {{ $email }}@if (! $loop->last), @endif
                                    @empty
                                        <span class="text-warning-emphasis"><i class="bi bi-exclamation-circle"></i> No email</span>
                                    @endforelse
                                </div>
                                @if ($contact->contact_name)
                                    <div class="small text-body-secondary">{{ $contact->contact_name }}</div>
                                @endif
                            </td>
                            <td class="small">{{ $contact->niche ?: '—' }}<div class="text-body-secondary">{{ $contact->postTypeLabel() }}</div></td>
                            <td class="text-end">{{ $contact->da ?? '—' }}</td>
                            <td class="text-end">{{ $contact->dr ?? '—' }}</td>
                            <td class="text-end">{{ $contact->spam_score === null ? '—' : $contact->spam_score.'%' }}</td>
                            <td class="text-end text-nowrap">{{ $contact->price === null ? '—' : $currency.rtrim(rtrim($contact->price, '0'), '.') }}</td>
                            <td>@include('user.marketing.contacts._status', ['status' => $contact->status])</td>
                            <td class="small text-body-secondary text-nowrap" title="Last changed {{ \App\Support\Format::local($contact->updated_at)->format('d M Y, H:i') }}">{{ \App\Support\Format::local($contact->created_at)->format('d M Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8">
                            <div class="empty-state"><i class="bi bi-person-lines-fill"></i>{{ $search !== '' || request('status') ? 'No contacts match.' : $user->name.' has not added any contacts yet.' }}</div>
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($contacts->hasPages())
            <div class="card-body border-top">{{ $contacts->links() }}</div>
        @endif
    </div>
@endsection
