@foreach (['success' => ['success', 'bi-check-circle-fill'], 'warning' => ['warning', 'bi-exclamation-circle-fill'], 'error' => ['danger', 'bi-exclamation-triangle-fill']] as $key => [$type, $icon])
    @if (session($key))
        <div class="alert alert-{{ $type }} alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
            <i class="bi {{ $icon }}"></i>
            <div>{{ session($key) }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
@endforeach
