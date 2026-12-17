@extends('layouts.app')

@section('title', 'Edit User')
@section('container-class', 'narrow')

@section('content')
    <div class="page-head"><h1>Edit User</h1></div>

    <div class="card">
        <form method="POST" action="{{ route('admin.users.update', $user) }}">
            @csrf
            @method('PUT')
            @include('admin.users._form')
        </form>
    </div>
@endsection
