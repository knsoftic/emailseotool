@extends('layouts.user')

@section('title', 'Webmail')

@section('content')
    <div class="page-header">
        <div>
            <h1>Webmail</h1>
            <p>Read and send email in the browser.</p>
        </div>
    </div>

    <div class="card">
        <div class="empty-state">
            <i class="bi bi-envelope-at"></i>
            You have no mailbox yet. Your administrator creates mailboxes for you.
        </div>
    </div>
@endsection
