@extends('layouts.admin')

@section('title', 'Role: '.$role->name)

@section('content')
    <div class="page-header">
        <div>
            <h1>{{ $role->name }}</h1>
            <p>{{ number_format($role->users_count) }} {{ \Illuminate\Support\Str::plural('user', $role->users_count) }} with this role. What you save counts for them at once.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.roles.update', $role) }}" style="max-width: 860px">
        @csrf
        @method('PUT')
        @include('admin.roles._form')
    </form>
@endsection
