@extends('layouts.admin')

@section('title', 'Change Password')

@section('content')
    <div class="page-header">
        <div>
            <h1>Change Password</h1>
            <p>Use a strong password you do not use anywhere else.</p>
        </div>
    </div>

    <div class="card" style="max-width: 520px">
        <div class="card-body p-4">
            @include('partials.password-form', ['action' => route('admin.password.update')])
        </div>
    </div>
@endsection
