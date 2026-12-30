@extends('layouts.admin')

@section('title', 'New Role')

@section('content')
    <div class="page-header">
        <div>
            <h1>New role</h1>
            <p>Give it a name and switch on what it allows. You can change it at any time.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.roles.store') }}" style="max-width: 860px">
        @csrf
        @include('admin.roles._form')
    </form>
@endsection
