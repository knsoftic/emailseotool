{{-- One activity row. Expects $log (ActivityLog) and $showUser (bool). --}}
<li class="list-group-item d-flex gap-3 align-items-start">
    <i class="bi {{ $log->icon() }} text-body-secondary fs-5 lh-1 mt-1"></i>
    <div class="min-w-0 flex-grow-1">
        <div class="text-break">
            @if ($showUser && $log->user)
                <a href="{{ route('admin.users.show', $log->user_id) }}" class="fw-semibold text-body text-decoration-none">{{ $log->user->name }}</a>
                <span class="text-body-secondary">·</span>
            @endif
            {{ $log->description }}
            @if ($log->by_admin)
                <span class="badge text-bg-light border ms-1" title="Done by an admin with &quot;Login as user&quot;">by admin</span>
            @endif
        </div>
        <div class="small text-body-secondary" title="{{ \App\Support\Format::local($log->created_at)->format('d M Y, H:i') }}">{{ $log->created_at->diffForHumans() }} · {{ \App\Support\Format::local($log->created_at)->format('d M Y, H:i') }}</div>
    </div>
</li>
