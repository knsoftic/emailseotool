{{--
    One on/off row of "Access and permissions" (admin/users/show).
    Expects: $id, $icon, $title, $help, $on. Then either $action (+ $method,
    $confirm, $fields) to switch it here, or $locked: why it cannot be
    switched here. Optional $note under the help text.
    public/js/app.js asks $confirm and sends the form when the switch moves.
--}}
<div class="switch-row">
    <div @class(['switch-row-icon', 'is-on' => $on])><i class="bi {{ $icon }}" aria-hidden="true"></i></div>
    <div class="switch-row-text">
        <div class="fw-semibold">
            {{ $title }}
            <span @class(['switch-state', 'is-on' => $on])>{{ $on ? 'On' : 'Off' }}</span>
        </div>
        <div class="small text-body-secondary">{{ $help }}</div>
        @if (! empty($note))
            <div class="small text-warning-emphasis">{{ $note }}</div>
        @endif
        @if (! empty($locked))
            <div class="small text-body-tertiary"><i class="bi bi-lock me-1" aria-hidden="true"></i>{{ $locked }}</div>
        @endif
    </div>
    @if (! empty($action))
        <form method="POST" action="{{ $action }}" data-switch-form data-confirm="{{ $confirm }}" class="ms-auto">
            @csrf
            @method($method ?? 'PATCH')
            @foreach ($fields ?? [] as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <div class="form-check form-switch form-switch-lg m-0">
                <input class="form-check-input" type="checkbox" role="switch" id="switch-{{ $id }}" @checked($on) aria-label="{{ $title }}: {{ $on ? 'on, click to turn off' : 'off, click to turn on' }}">
            </div>
            <noscript><button type="submit" class="btn btn-sm btn-outline-secondary mt-1">{{ $on ? 'Turn off' : 'Turn on' }}</button></noscript>
        </form>
    @else
        <div class="form-check form-switch form-switch-lg m-0 ms-auto">
            <input class="form-check-input" type="checkbox" role="switch" @checked($on) disabled aria-label="{{ $title }}: {{ $on ? 'on' : 'off' }}">
        </div>
    @endif
</div>
