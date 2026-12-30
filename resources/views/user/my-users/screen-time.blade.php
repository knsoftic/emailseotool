@extends('layouts.user')

@section('title', $user->name.' · Screen time')

@section('content')
    @include('user.my-users._header', ['title' => 'Screen time'])

    @include('shared.student.screen-time', ['listUrl' => route('my-users.screen-time', $user)])
@endsection
