@extends('layouts.app')

@section('title', 'Add User')
@section('container-class', 'narrow')

@section('content')
    <div class="page-head"><h1>Add User</h1></div>

    <div class="card">
        <form method="POST" action="{{ route('admin.users.store') }}">
            @csrf
            @include('admin.users._form')
        </form>
    </div>
@endsection
