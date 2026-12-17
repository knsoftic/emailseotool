@extends('layouts.admin')

@section('title', 'Add User')

@section('content')
    <div class="page-header">
        <div>
            <h1>Add User</h1>
            <p>The user signs in at <a href="{{ route('login') }}">{{ route('login') }}</a>. After saving you can create their mailboxes.</p>
        </div>
    </div>

    <div class="card" style="max-width: 860px">
        <div class="card-body p-4">
            <form method="POST" action="{{ route('admin.users.store') }}">
                @csrf
                @include('admin.users._form')
            </form>
        </div>
    </div>
@endsection
