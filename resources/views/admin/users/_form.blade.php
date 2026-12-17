<div class="row g-3">
    <div class="col-md-6">
        <label for="name" class="form-label">Full name</label>
        <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}"
               @class(['form-control', 'is-invalid' => $errors->has('name')]) required>
        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    <div class="col-md-6">
        <label for="email" class="form-label">Email (login)</label>
        <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}"
               @class(['form-control', 'is-invalid' => $errors->has('email')]) required>
        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    <div class="col-md-6">
        <label for="password" class="form-label">Password</label>
        <input id="password" type="password" name="password" autocomplete="new-password"
               @class(['form-control', 'is-invalid' => $errors->has('password')]) @required(! $user->exists)>
        @error('password')
            <div class="invalid-feedback">{{ $message }}</div>
        @else
            <div class="form-text">{{ $user->exists ? 'Leave blank to keep the current password.' : 'At least 8 characters.' }}</div>
        @enderror
    </div>

    <div class="col-md-6">
        <label for="password_confirmation" class="form-label">Confirm password</label>
        <input id="password_confirmation" type="password" name="password_confirmation" class="form-control"
               autocomplete="new-password" @required(! $user->exists)>
    </div>

    <div class="col-12">
        <input type="hidden" name="is_active" value="0">
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1"
                   @checked(old('is_active', $user->is_active))>
            <label class="form-check-label" for="is_active">Active — the user can log in</label>
        </div>
    </div>
</div>

<hr class="my-4">

<div class="d-flex gap-2">
    <button type="submit" class="btn btn-primary">{{ $user->exists ? 'Save changes' : 'Create user' }}</button>
    <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary">Cancel</a>
</div>
