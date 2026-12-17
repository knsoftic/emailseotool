{{-- Expects: $action (form URL) --}}
<form method="POST" action="{{ $action }}">
    @csrf
    @method('PUT')

    <div class="mb-3">
        <label for="current_password" class="form-label">Current password</label>
        <input id="current_password" type="password" name="current_password" autocomplete="current-password" required
               @class(['form-control', 'is-invalid' => $errors->has('current_password')])>
        @error('current_password') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    <div class="mb-3">
        <label for="password" class="form-label">New password</label>
        <input id="password" type="password" name="password" autocomplete="new-password" required
               @class(['form-control', 'is-invalid' => $errors->has('password')])>
        @error('password')
            <div class="invalid-feedback">{{ $message }}</div>
        @else
            <div class="form-text">At least 8 characters.</div>
        @enderror
    </div>

    <div class="mb-4">
        <label for="password_confirmation" class="form-label">Confirm new password</label>
        <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" autocomplete="new-password" required>
    </div>

    <button type="submit" class="btn btn-primary">Update password</button>
</form>
