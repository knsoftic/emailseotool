@extends('layouts.user')

@section('title', 'Change Password')

@section('content')
    <div class="page-header">
        <div>
            <h1>Change Password</h1>
            <p>Replace the password your administrator gave you with your own.</p>
        </div>
    </div>

    <div class="card" style="max-width: 520px">
        <div class="card-body p-4">
            @include('partials.password-form', ['action' => route('password.update')])
        </div>
    </div>
@endsection
