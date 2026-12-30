@extends('layouts.user')

@section('title', $user->name.' · Campaigns')

@section('content')
    @include('user.my-users._header', ['title' => 'Campaigns'])

    @include('shared.student.campaigns', ['showMailboxes' => auth()->user()->may('team.mailboxes')])
@endsection
