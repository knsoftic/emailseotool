@extends('layouts.auth')

@section('title', 'Admin Login')
@section('body-class', 'panel-admin panel-auth')
@section('subtitle', 'Admin Panel — sign in to manage the platform')

@section('content')
    @include('partials.login-form', ['action' => route('admin.login')])
@endsection

@section('footnote', 'Restricted area. Access is logged.')
