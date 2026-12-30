@extends('layouts.admin')

@section('title', $user->name.' · Contacts')

@section('content')
    @include('admin.users._marketing-header', ['title' => 'Contacts'])

    @include('shared.student.contacts', ['listUrl' => route('admin.users.contacts', $user)])
@endsection
