@extends('layouts.user')

@section('title', $user->name.' · Activity')

@section('content')
    @include('user.my-users._header', ['title' => 'Activity'])

    <div class="card">
        @if ($feed->isEmpty())
            <div class="empty-state"><i class="bi bi-moon"></i>Nothing recorded yet.</div>
        @else
            <ul class="list-group list-group-flush">
                @foreach ($feed as $log)
                    @include('admin.activity._feed', ['log' => $log, 'showUser' => false])
                @endforeach
            </ul>
            @if ($feed->hasPages())
                <div class="card-body border-top">{{ $feed->links() }}</div>
            @endif
        @endif
    </div>
@endsection
