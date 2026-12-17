@php($isSelf = $user->exists && $user->is(auth()->user()))

<div class="row">
    <div class="field">
        <label for="name">Name</label>
        <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" required>
        @error('name') <div class="error">{{ $message }}</div> @enderror
    </div>

    <div class="field">
        <label for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" required>
        @error('email') <div class="error">{{ $message }}</div> @enderror
    </div>
</div>

<div class="row">
    <div class="field">
        <label for="password">Password</label>
        <input id="password" type="password" name="password" autocomplete="new-password" @required(! $user->exists)>
        @if ($user->exists) <div class="hint">Leave blank to keep the current password.</div> @endif
        @error('password') <div class="error">{{ $message }}</div> @enderror
    </div>

    <div class="field">
        <label for="password_confirmation">Confirm password</label>
        <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" @required(! $user->exists)>
    </div>
</div>

<div class="row">
    <div class="field">
        <label for="role">Role</label>
        <select id="role" name="role" @disabled($isSelf)>
            @foreach (\App\Models\User::ROLES as $role)
                <option value="{{ $role }}" @selected(old('role', $user->role) === $role)>{{ ucfirst($role) }}</option>
            @endforeach
        </select>
        @if ($isSelf)
            <input type="hidden" name="role" value="{{ $user->role }}">
            <div class="hint">You cannot change your own role.</div>
        @endif
        @error('role') <div class="error">{{ $message }}</div> @enderror
    </div>

    <div class="field">
        <label>Status</label>
        <input type="hidden" name="is_active" value="0">
        <label class="check">
            <input type="checkbox" name="is_active" value="1"
                   @checked(old('is_active', $user->is_active)) @disabled($isSelf)>
            Active (can log in)
        </label>
        @if ($isSelf)
            <input type="hidden" name="is_active" value="1">
            <div class="hint">You cannot deactivate yourself.</div>
        @endif
    </div>
</div>

<div class="actions">
    <button type="submit" class="btn btn-primary">{{ $user->exists ? 'Save Changes' : 'Create User' }}</button>
    <a href="{{ route('admin.users.index') }}" class="btn">Cancel</a>
</div>
