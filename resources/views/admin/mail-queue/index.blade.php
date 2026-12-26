@extends('layouts.admin')

@section('title', 'Email Queue')

@section('content')
    <div class="page-header">
        <div>
            <h1>Email Queue</h1>
            <p>Emails waiting to leave the server, how fast they go out, and whether port 25 is open.</p>
        </div>
        <a href="{{ route('admin.mail-server.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-hdd-network me-1"></i> Mail Server
        </a>
    </div>

    @if ($status === null)
        <div class="alert alert-warning d-flex gap-2">
            <i class="bi bi-hourglass-split"></i>
            <div>
                The queue is not connected on this server yet. Run <code>deploy/mail-queue-install.sh</code> once as root
                (see <code>docs/INSTALLATION.md</code>, part B6). The figures show up here within a minute.
            </div>
        </div>
    @endif

    <div id="queue-figures">@include('admin.mail-queue._figures')</div>

    <div class="card mb-3" id="speed">
        <div class="card-header">Sending speed</div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.mail-queue.update') }}" class="row g-3 align-items-end">
                @csrf
                @method('PUT')
                <div class="col-lg-auto">
                    <div class="btn-group speed-choice" role="radiogroup" aria-label="Emails a minute">
                        @foreach (range(1, $maxPerMinute) as $n)
                            <input type="radio" class="btn-check" name="per_minute" id="speed-{{ $n }}" value="{{ $n }}" @checked((int) old('per_minute', $wantedSpeed) === $n) required>
                            <label class="btn btn-outline-primary" for="speed-{{ $n }}">{{ $n }}</label>
                        @endforeach
                    </div>
                    <span class="ms-2 text-body-secondary text-nowrap">a minute</span>
                    @error('per_minute')
                        <div class="text-danger small mt-1">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-lg-auto">
                    <button type="submit" class="btn btn-primary">Save speed</button>
                </div>
                <div class="col-lg small text-body-secondary">
                    The most emails that leave in one minute, one after the other, for all websites on this server together.
                    The hosting provider allows {{ $maxPerMinute }} a minute; a lower speed keeps port 25 open longer.
                </div>
            </form>
        </div>
    </div>

    <div id="queue-list" data-live-url="{{ route('admin.mail-queue.live', request()->query()) }}">@include('admin.mail-queue._list')</div>
@endsection

@push('scripts')
    <script src="{{ \App\Support\Asset::url('js/mail-queue.js') }}"></script>
@endpush
