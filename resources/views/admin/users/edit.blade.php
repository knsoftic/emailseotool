@extends('layouts.admin')

@section('title', 'Edit User')

@section('content')
    <div class="page-header">
        <div class="d-flex align-items-center gap-3">
            <x-avatar :name="$user->name" size="lg" />
            <div>
                <h1>{{ $user->name }}</h1>
                <p>{{ '@'.$user->username }} · Created {{ \App\Support\Format::local($user->created_at)->format('d M Y') }} · <x-status-badge :status="$user->status()" /></p>
            </div>
        </div>
    </div>

    <div class="card" style="max-width: 860px">
        <div class="card-body p-4">
            <form method="POST" action="{{ route('admin.users.update', $user) }}">
                @csrf
                @method('PUT')
                @include('admin.users._form')
            </form>
        </div>
    </div>
@endsection
