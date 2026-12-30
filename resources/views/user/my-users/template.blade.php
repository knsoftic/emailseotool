@extends('layouts.user')

@section('title', $template->name.' · '.$user->name)

@section('content')
    @include('user.my-users._header', ['title' => $template->name])

    @include('shared.student.template', ['previewUrl' => route('my-users.templates.preview', [$user, $template])])
@endsection
