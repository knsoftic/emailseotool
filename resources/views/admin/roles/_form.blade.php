{{-- Fields of a role. Expects $role. --}}
@php($ticked = $errors->any() ? (array) old('permissions', []) : $role->permissions)

<div class="card mb-3">
    <div class="card-body p-4">
        <div class="row g-3">
            <div class="col-md-5">
                <label for="name" class="form-label">Name</label>
                <input id="name" type="text" name="name" value="{{ old('name', $role->name) }}" maxlength="40" placeholder="e.g. Senior teacher"
                       @class(['form-control', 'is-invalid' => $errors->has('name')]) required autocomplete="off">
                @error('name')
                    <div class="invalid-feedback">{{ $message }}</div>
                @else
                    <div class="form-text">The person sees it under their own name.</div>
                @enderror
            </div>
            <div class="col-md-7">
                <label for="description" class="form-label">Note <span class="text-body-secondary">(optional)</span></label>
                <input id="description" type="text" name="description" value="{{ old('description', $role->description) }}" maxlength="255"
                       @class(['form-control', 'is-invalid' => $errors->has('description')])>
                @error('description')
                    <div class="invalid-feedback">{{ $message }}</div>
                @else
                    <div class="form-text">Only for you: who gets this role.</div>
                @enderror
            </div>
        </div>
    </div>
</div>

@foreach (\App\Models\Role::PERMISSIONS as $group => $permissions)
    <div class="card mb-3" role="group" aria-labelledby="group-{{ $loop->index }}">
        <div class="card-header fw-semibold" id="group-{{ $loop->index }}">{{ $group }}</div>
        <div class="switch-list">
            @foreach ($permissions as $permission => [$title, $help])
                @php($id = 'may-'.str_replace('.', '-', $permission))
                <div class="switch-row">
                    <label class="switch-row-text" for="{{ $id }}">
                        <span class="fw-semibold d-block">{{ $title }}</span>
                        <span class="small text-body-secondary" id="{{ $id }}-help">{{ $help }}</span>
                    </label>
                    <div class="form-check form-switch form-switch-lg m-0 ms-auto">
                        <input class="form-check-input" type="checkbox" role="switch" name="permissions[]" value="{{ $permission }}" id="{{ $id }}"
                               aria-describedby="{{ $id }}-help" @checked(in_array($permission, $ticked, true))>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endforeach
@if ($errors->has('permissions') || $errors->has('permissions.*'))
    <div class="alert alert-danger">{{ $errors->first('permissions') ?: $errors->first('permissions.*') }}</div>
@endif

<div class="d-flex gap-2">
    <button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1"></i> {{ $role->exists ? 'Save role' : 'Create role' }}</button>
    <a href="{{ route('admin.roles.index') }}" class="btn btn-outline-secondary">Cancel</a>
</div>
