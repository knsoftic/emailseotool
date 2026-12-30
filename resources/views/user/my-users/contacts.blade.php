@extends('layouts.user')

@section('title', $user->name.' · Contacts')

@section('content')
    @include('user.my-users._header', ['title' => 'Contacts'])

    @include('shared.student.contacts', ['listUrl' => route('my-users.contacts', $user)])
@endsection
