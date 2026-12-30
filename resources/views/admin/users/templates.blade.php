@extends('layouts.admin')

@section('title', $user->name.' · Templates')

@section('content')
    @include('admin.users._marketing-header', ['title' => 'Templates'])

    @include('shared.student.templates', ['templateRoute' => 'admin.users.templates.show'])
@endsection
