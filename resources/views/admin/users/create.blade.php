@extends('layouts.admin')

@section('title', 'Add User')

@section('content')
    <div class="page-header">
        <div>
            <h1>Add User</h1>
            <p>The user signs in at <a href="{{ route('login') }}">{{ route('login') }}</a> with this email and password.</p>
        </div>
    </div>

    <div class="card" style="max-width: 760px">
        <div class="card-body p-4">
            <form method="POST" action="{{ route('admin.users.store') }}">
                @csrf
                @include('admin.users._form')
            </form>
        </div>
    </div>
@endsection
