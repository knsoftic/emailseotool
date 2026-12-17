<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <div class="login-wrap">
        <div class="card">
            <h1>{{ config('app.name') }}</h1>
            <p class="sub muted">Sign in to your account</p>

            <form method="POST" action="{{ route('login') }}">
                @csrf

                <div class="field">
                    <label for="email">Email</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
                    @error('email') <div class="error">{{ $message }}</div> @enderror
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <input id="password" type="password" name="password" required autocomplete="current-password">
                    @error('password') <div class="error">{{ $message }}</div> @enderror
                </div>

                <div class="field">
                    <label class="check"><input type="checkbox" name="remember" value="1"> Remember me</label>
                </div>

                <button type="submit" class="btn btn-primary w-full">Login</button>
            </form>

            <p class="hint" style="text-align:center;margin-top:18px">
                Don't have an account? Ask your admin to create one.
            </p>
        </div>
    </div>
</body>
</html>
