@extends('layouts.admin')

@section('title', 'Edit Domain')

@section('content')
    <div class="page-header">
        <div>
            <h1>{{ $domain->name }}</h1>
            <p>The domain name cannot be changed because mailboxes use it.</p>
        </div>
    </div>

    <div class="card" style="max-width: 760px">
        <div class="card-body p-4">
            <form method="POST" action="{{ route('admin.domains.update', $domain) }}">
                @csrf
                @method('PUT')

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="name">Domain name</label>
                        <input id="name" type="text" class="form-control" value="{{ $domain->name }}" disabled>
                    </div>

                    <div class="col-md-6">
                        <label for="mail_host" class="form-label">Mail server host</label>
                        <input id="mail_host" type="text" name="mail_host" value="{{ old('mail_host', $domain->mail_host) }}"
                               @class(['form-control', 'is-invalid' => $errors->has('mail_host')]) required>
                        @error('mail_host')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @else
                            <div class="form-text">Changing it clears the DNS results; check DNS again afterwards.</div>
                        @enderror
                    </div>

                    <div class="col-12">
                        <input type="hidden" name="is_active" value="0">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" @checked(old('is_active', $domain->is_active))>
                            <label class="form-check-label" for="is_active">Active — mailboxes can be created and mail is accepted</label>
                        </div>
                    </div>
                </div>

                <hr class="my-4">

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Save changes</button>
                    <a href="{{ route('admin.domains.show', $domain) }}" class="btn btn-outline-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
@endsection
