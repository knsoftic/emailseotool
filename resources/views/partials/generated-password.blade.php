@if ($generated = session('generated_password'))
    <div class="alert alert-info border-info-subtle" role="alert">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <i class="bi bi-key-fill"></i>
            <strong>{{ $generated['kind'] }} for {{ $generated['for'] }}:</strong>
            <code class="fs-6 px-2 py-1 rounded bg-body user-select-all">{{ $generated['password'] }}</code>
            <x-copy-button :value="$generated['password']" />
        </div>
        <div class="small mt-2">
            <i class="bi bi-exclamation-triangle"></i>
            Copy it now and give it to the user safely. It is shown only once and is stored only as a hash.
        </div>
    </div>
@endif
