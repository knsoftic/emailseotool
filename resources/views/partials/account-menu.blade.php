{{-- Expects: $account (Admin or User), $role, $passwordRoute, $logoutRoute --}}
<div class="dropdown">
    <button type="button" class="btn account-btn dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
        <x-avatar :name="$account->name" />
        <span class="d-none d-sm-inline text-start lh-sm">
            <span class="d-block fw-semibold">{{ $account->name }}</span>
            <span class="d-block small text-body-secondary">{{ $role }}</span>
        </span>
    </button>
    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
        <li><h6 class="dropdown-header">{{ $account->email }}</h6></li>
        <li><a class="dropdown-item" href="{{ $passwordRoute }}"><i class="bi bi-shield-lock me-2"></i>Change password</a></li>
        <li><hr class="dropdown-divider"></li>
        <li>
            <form method="POST" action="{{ $logoutRoute }}">
                @csrf
                <button type="submit" class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>Logout</button>
            </form>
        </li>
    </ul>
</div>
