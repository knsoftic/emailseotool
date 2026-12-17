@extends('layouts.admin')

@section('title', 'Add Domain')

@section('content')
    <div class="page-header">
        <div>
            <h1>Add Domain</h1>
            <p>After adding, you get the exact DNS records to set at your domain provider.</p>
        </div>
    </div>

    <div class="card" style="max-width: 760px">
        <div class="card-body p-4">
            <form method="POST" action="{{ route('admin.domains.store') }}">
                @csrf

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="name" class="form-label">Domain name</label>
                        <input id="name" type="text" name="name" value="{{ old('name') }}" placeholder="hunario.com"
                               @class(['form-control', 'is-invalid' => $errors->has('name')]) required autofocus>
                        @error('name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @else
                            <div class="form-text">Without http:// or www.</div>
                        @enderror
                    </div>

                    <div class="col-md-6">
                        <label for="mail_host" class="form-label">Mail server host <span class="text-body-secondary">(optional)</span></label>
                        <input id="mail_host" type="text" name="mail_host" value="{{ old('mail_host') }}"
                               placeholder="{{ config('mailserver.hostname') ?: 'mail.yourdomain.com' }}"
                               @class(['form-control', 'is-invalid' => $errors->has('mail_host')])>
                        @error('mail_host')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @else
                            <div class="form-text">
                                Empty: {{ config('mailserver.hostname') ? config('mailserver.hostname').' (server default)' : 'mail.<domain>' }}.
                                The MX record will point here.
                            </div>
                        @enderror
                    </div>

                    <div class="col-12">
                        <input type="hidden" name="is_active" value="0">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" @checked(old('is_active', true))>
                            <label class="form-check-label" for="is_active">Active — mailboxes can be created and mail is accepted</label>
                        </div>
                    </div>
                </div>

                <div class="alert alert-info d-flex gap-2 mt-4 mb-0">
                    <i class="bi bi-key"></i>
                    <div>A 2048-bit DKIM key is created for the domain. The private key is stored encrypted.</div>
                </div>

                <hr class="my-4">

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Add domain</button>
                    <a href="{{ route('admin.domains.index') }}" class="btn btn-outline-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
@endsection
