@extends('layouts.user')

@section('title', 'Edit '.$contact->domain)

@section('content')
    <div class="page-header">
        <div>
            <h1>{{ $contact->domain }}</h1>
            <p>Added {{ auth()->user()->localTime($contact->created_at)->format('d M Y') }} · last changed {{ auth()->user()->localTime($contact->updated_at)->format('d M Y, H:i') }}</p>
        </div>
        @include('user.marketing.contacts._status', ['status' => $contact->status])
    </div>

    <div class="card" style="max-width: 900px">
        <div class="card-body p-4">
            <form method="POST" action="{{ route('marketing.contacts.update', $contact->id) }}">
                @csrf
                @method('PUT')
                @include('user.marketing.contacts._form')

                <div class="d-flex flex-wrap gap-2 mt-4">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> Save changes</button>
                    <a href="{{ $back }}" class="btn btn-link text-body-secondary">Cancel</a>
                </div>
            </form>
        </div>
        <div class="card-footer bg-transparent">
            <form method="POST" action="{{ route('marketing.contacts.destroy', $contact->id) }}" data-confirm="Delete {{ $contact->domain }} from your contacts?">
                @csrf
                @method('DELETE')
                <input type="hidden" name="back" value="{{ $back }}">
                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1"></i> Delete contact</button>
            </form>
        </div>
    </div>
@endsection
