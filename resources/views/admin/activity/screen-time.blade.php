@extends('layouts.admin')

@section('title', 'Screen time · '.$student->name)

@use('App\Support\Format')

@section('content')
    <div class="page-header">
        <div>
            <h1>Screen time: {{ $student->name }}</h1>
            <p>
                Time the user panel was on {{ $student->name }}'s screen (tab in front, window focused), and how much of it with mouse or keyboard.
                Idle = on screen, but no mouse or keyboard for {{ $idleAfter }} seconds. Times are {{ Format::displayTimezone() }}.
            </p>
        </div>
        <a href="{{ route('admin.activity.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Student Activity</a>
    </div>

    @include('shared.student.screen-time', ['listUrl' => route('admin.activity.screen-time', $student)])
@endsection
