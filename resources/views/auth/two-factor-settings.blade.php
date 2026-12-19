@extends($layout)

@section('title', 'Two-factor login')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="d-flex flex-wrap align-items-center gap-2">
                Two-factor login
                @if ($account->hasTwoFactor())
                    <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle">On</span>
                @else
                    <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border">Off</span>
                @endif
            </h1>
            <p>After your password, sign-in also asks for a 6-digit code from an app on your phone. Someone who learns your password still cannot get in.</p>
        </div>
    </div>

    @if ($codes)
        <div class="alert alert-warning" role="alert">
            <div class="fw-semibold mb-2"><i class="bi bi-key-fill me-1"></i> Your recovery codes</div>
            <p class="small mb-2">If you lose your phone, each code lets you sign in once. Save them somewhere safe now (a password manager, or printed). They are shown only this one time.</p>
            <div class="row row-cols-2 row-cols-md-4 g-2 mb-2">
                @foreach ($codes as $code)
                    <div class="col"><code class="d-block text-center fs-6 px-2 py-1 rounded bg-body user-select-all">{{ $code }}</code></div>
                @endforeach
            </div>
            <x-copy-button :value="implode(PHP_EOL, $codes)" />
        </div>
    @endif

    @if ($blocked)
        <div class="alert alert-info d-flex gap-2">
            <i class="bi bi-info-circle"></i>
            <div>You are using "Login as user". Only {{ $account->name }} can turn two-factor login on or off for this account. An admin can turn it off on the user's page in the admin panel.</div>
        </div>
    @endif

    <div class="card" style="max-width: 720px">
        <div class="card-body p-4">
            @if ($account->hasTwoFactor())
                <p class="mb-1"><i class="bi bi-shield-check text-success me-1"></i> On since {{ \App\Support\Format::local($account->two_factor_confirmed_at, $account)->format('d M Y') }}.</p>
                <p class="small text-body-secondary">
                    Recovery codes left: {{ $account->recoveryCodesLeft() }} of {{ \App\Services\Auth\TwoFactor::RECOVERY_CODES }}.
                </p>

                @unless ($blocked)
                    <hr>
                    <div class="row g-4">
                        <div class="col-md-6">
                            <form method="POST" action="{{ route($routes['recovery']) }}">
                                @csrf
                                <h2 class="h6">New recovery codes</h2>
                                <p class="small text-body-secondary">The old codes stop working.</p>
                                <label for="recovery-password" class="form-label small">Your password</label>
                                <input id="recovery-password" type="password" name="password" autocomplete="current-password" required
                                       @class(['form-control mb-2', 'is-invalid' => $errors->recovery->has('password')])>
                                @if ($errors->recovery->has('password'))
                                    <div class="invalid-feedback d-block mb-2">{{ $errors->recovery->first('password') }}</div>
                                @endif
                                <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-arrow-repeat me-1"></i> Make new codes</button>
                            </form>
                        </div>
                        <div class="col-md-6">
                            <form method="POST" action="{{ route($routes['disable']) }}" data-confirm="Turn off two-factor login? Signing in will need only your password.">
                                @csrf
                                @method('DELETE')
                                <h2 class="h6">Turn off</h2>
                                <p class="small text-body-secondary">Sign-in will need only your password.</p>
                                <label for="disable-password" class="form-label small">Your password</label>
                                <input id="disable-password" type="password" name="password" autocomplete="current-password" required
                                       @class(['form-control mb-2', 'is-invalid' => $errors->disable->has('password')])>
                                @if ($errors->disable->has('password'))
                                    <div class="invalid-feedback d-block mb-2">{{ $errors->disable->first('password') }}</div>
                                @endif
                                <button type="submit" class="btn btn-outline-danger"><i class="bi bi-shield-x me-1"></i> Turn off</button>
                            </form>
                        </div>
                    </div>
                @endunless
            @elseif ($secret && ! $blocked)
                <h2 class="h6">1. Scan this code with the app</h2>
                <p class="small text-body-secondary">
                    Use Google Authenticator, Microsoft Authenticator or any authenticator app: tap "+" or "Add account", then "Scan a QR code".
                </p>
                <div class="d-flex flex-wrap align-items-start gap-4 mb-4">
                    <div class="two-factor-qr p-2 bg-white border rounded" role="img" aria-label="QR code for the authenticator app">{!! $qrCode !!}</div>
                    <div class="small">
                        <div class="text-body-secondary mb-1">Cannot scan? Enter this key in the app instead:</div>
                        <code class="d-inline-block fs-6 px-2 py-1 rounded bg-body-tertiary user-select-all">{{ $secretText }}</code>
                        <div class="mt-2"><x-copy-button :value="$secret" /></div>
                        <div class="text-body-secondary mt-2">Account: {{ $account->email }} · Time-based</div>
                    </div>
                </div>

                <h2 class="h6">2. Enter the code the app shows</h2>
                <form method="POST" action="{{ route($routes['confirm']) }}" class="mb-3" style="max-width: 320px">
                    @csrf
                    <div class="input-group has-validation">
                        <input type="text" name="code" inputmode="numeric" maxlength="12" placeholder="123456" aria-label="6-digit code"
                               @class(['form-control', 'is-invalid' => $errors->has('code')]) required autofocus autocomplete="one-time-code">
                        <button type="submit" class="btn btn-primary">Turn on</button>
                        @error('code') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </form>
                <form method="POST" action="{{ route($routes['cancel']) }}">
                    @csrf
                    <button type="submit" class="btn btn-link px-0 text-body-secondary">Cancel</button>
                </form>
            @else
                <p>You need a phone with an authenticator app, for example Google Authenticator or Microsoft Authenticator (free).</p>
                <ol class="small text-body-secondary">
                    <li>Scan a QR code with the app.</li>
                    <li>Enter the code it shows, to check it works.</li>
                    <li>Save the recovery codes, for when you lose your phone.</li>
                </ol>
                @unless ($blocked)
                    <form method="POST" action="{{ route($routes['start']) }}">
                        @csrf
                        <button type="submit" class="btn btn-primary"><i class="bi bi-shield-lock me-1"></i> Set up two-factor login</button>
                    </form>
                @endunless
            @endif
        </div>
    </div>
@endsection
