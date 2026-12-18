{{-- Header for a student's outreach pages. Expects $user and $title. --}}
<div class="page-header">
    <div class="d-flex align-items-center gap-3">
        <x-avatar :name="$user->name" size="lg" />
        <div>
            <h1>{{ $title }}</h1>
            <p><a href="{{ route('admin.users.show', $user) }}" class="text-decoration-none">{{ $user->name }}</a> · {{ '@'.$user->username }} · read-only</p>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.users.contacts', $user) }}" @class(['btn', 'btn-primary' => request()->routeIs('admin.users.contacts'), 'btn-outline-secondary' => ! request()->routeIs('admin.users.contacts')])>
            <i class="bi bi-person-lines-fill me-1"></i> Contacts
        </a>
        <a href="{{ route('admin.users.templates', $user) }}" @class(['btn', 'btn-primary' => request()->routeIs('admin.users.templates*'), 'btn-outline-secondary' => ! request()->routeIs('admin.users.templates*')])>
            <i class="bi bi-file-earmark-richtext me-1"></i> Templates
        </a>
        <a href="{{ route('admin.activity.index', ['user' => $user->id]) }}#activity" class="btn btn-outline-secondary">
            <i class="bi bi-clock-history me-1"></i> Activity
        </a>
    </div>
</div>
