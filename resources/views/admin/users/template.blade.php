@extends('layouts.admin')

@section('title', $template->name.' · '.$user->name)

@section('content')
    @include('admin.users._marketing-header', ['title' => $template->name])

    @include('shared.student.template', ['previewUrl' => route('admin.users.templates.preview', [$user, $template])])
@endsection
