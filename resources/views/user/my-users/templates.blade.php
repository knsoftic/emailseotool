@extends('layouts.user')

@section('title', $user->name.' · Templates')

@section('content')
    @include('user.my-users._header', ['title' => 'Templates'])

    @include('shared.student.templates', ['templateRoute' => 'my-users.templates.show'])
@endsection
