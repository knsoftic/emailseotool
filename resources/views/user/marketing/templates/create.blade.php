@extends('layouts.user')

@section('title', 'New template')

@section('content')
    <div class="page-header">
        <div>
            <h1>New template</h1>
            <p>Write the email once; placeholders are filled in from each contact when it is sent.</p>
        </div>
        <a href="{{ route('marketing.templates.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Templates
        </a>
    </div>

    <div class="card" style="max-width: 960px">
        <div class="card-body p-4">
            @include('user.marketing.templates._form', [
                'action' => route('marketing.templates.store'),
                'method' => 'POST',
            ])
        </div>
    </div>
@endsection
