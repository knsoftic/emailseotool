@extends('layouts.admin')

@section('title', 'Niches')

@section('content')
    <div class="page-header">
        <div>
            <h1>Niches</h1>
            <p>The niches students choose for their contacts, in the contact form and in the sample sheet. Renaming one renames it on every contact.</p>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-4">
            <div class="card">
                <div class="card-body p-4">
                    <form method="POST" action="{{ route('admin.niches.store') }}">
                        @csrf
                        <label for="name" class="form-label fw-semibold">Add a niche</label>
                        <div class="input-group has-validation">
                            <input id="name" type="text" name="name" value="{{ old('name') }}" maxlength="60" placeholder="e.g. Technology"
                                   @class(['form-control', 'is-invalid' => $errors->has('name')]) required autocomplete="off">
                            <button type="submit" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Add</button>
                            @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-text">For example General, News, Entertainment, Health, Technology. Up to {{ $max }}.</div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span class="fw-semibold">{{ $niches->count() }} {{ $niches->count() === 1 ? 'niche' : 'niches' }}</span>
                    <span class="small text-body-secondary">Used by: contacts of all students</span>
                </div>
                @if ($niches->isEmpty())
                    <div class="empty-state">
                        <i class="bi bi-tags"></i>
                        No niches yet. Add the first one; students then choose it for their contacts.
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th class="text-end">Used by</th>
                                    <th class="text-end"><span class="visually-hidden">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($niches as $niche)
                                    @php($field = 'rename_'.$niche->id)
                                    <tr>
                                        <td>
                                            <form method="POST" action="{{ route('admin.niches.update', $niche) }}" class="d-flex gap-2">
                                                @csrf
                                                @method('PUT')
                                                <div class="flex-grow-1">
                                                    <input type="text" name="{{ $field }}" value="{{ old($field, $niche->name) }}" maxlength="60" required
                                                           aria-label="Name of {{ $niche->name }}" @class(['form-control form-control-sm', 'is-invalid' => $errors->has($field)])>
                                                    @error($field) <div class="invalid-feedback">{{ $message }}</div> @enderror
                                                </div>
                                                <button type="submit" class="btn btn-sm btn-outline-secondary text-nowrap" title="Save the new name">
                                                    <i class="bi bi-check-lg"></i><span class="d-none d-md-inline ms-1">Rename</span>
                                                </button>
                                            </form>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            {{ number_format($usage[$niche->name] ?? 0) }} {{ ($usage[$niche->name] ?? 0) === 1 ? 'contact' : 'contacts' }}
                                        </td>
                                        <td class="text-end">
                                            <form method="POST" action="{{ route('admin.niches.destroy', $niche) }}" class="d-inline"
                                                  data-confirm="Remove the niche &quot;{{ $niche->name }}&quot; from the list? Contacts that have it keep it until they are edited.">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Remove {{ $niche->name }}" aria-label="Remove {{ $niche->name }}">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
