@extends('layouts.auth')

@section('title', 'Login')
@section('body-class', 'panel-user panel-auth')
@section('subtitle', 'Sign in to your account')

@section('content')
    @include('partials.login-form', ['action' => route('login'), 'forgot' => route('password.request')])
@endsection

@section('footnote', "Don't have an account? Ask your administrator to create one.")
