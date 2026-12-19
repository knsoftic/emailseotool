@extends('layouts.user')

@section('title', 'Add contact')

@section('content')
    <div class="page-header">
        <div>
            <h1>Add contact</h1>
            <p>A website you want to reach out to. Only the website is required; fill in what you know.</p>
        </div>
        <a href="{{ route('marketing.contacts.import') }}" class="btn btn-outline-secondary">
            <i class="bi bi-upload me-1"></i> Import many at once
        </a>
    </div>

    @if (auth()->user()->contactRoom() === 0)
        <div class="alert alert-warning" style="max-width: 900px">
            <i class="bi bi-exclamation-triangle me-1"></i> {{ \App\Http\Controllers\User\Marketing\ContactController::limitMessage(auth()->user()) }}
        </div>
    @endif

    <div class="card" style="max-width: 900px">
        <div class="card-body p-4">
            <form method="POST" action="{{ route('marketing.contacts.store') }}">
                @csrf
                @include('user.marketing.contacts._form')

                <div class="d-flex flex-wrap gap-2 mt-4">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> Save contact</button>
                    <button type="submit" name="add_another" value="1" class="btn btn-outline-secondary">Save and add another</button>
                    <a href="{{ $back }}" class="btn btn-link text-body-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
@endsection
