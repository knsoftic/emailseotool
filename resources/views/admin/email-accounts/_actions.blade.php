{{-- Expects: $account, $from ('list' or 'user') --}}
@if ($showEdit ?? true)
    <a href="{{ route('admin.email-accounts.edit', $account) }}" class="btn btn-sm btn-outline-secondary" title="Edit"><i class="bi bi-pencil"></i><span class="visually-hidden">Edit</span></a>
@endif
<div class="dropdown d-inline-block">
    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown" aria-expanded="false" title="More actions">
        <i class="bi bi-three-dots"></i><span class="visually-hidden">More actions for {{ $account->email }}</span>
    </button>
    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
        <li>
            <form method="POST" action="{{ route('admin.email-accounts.reset-password', $account) }}"
                  data-confirm="Create a new password for {{ $account->email }}? The old password stops working.">
                @csrf
                <input type="hidden" name="from" value="{{ $from }}">
                <button type="submit" class="dropdown-item"><i class="bi bi-key me-2"></i>Reset password</button>
            </form>
        </li>
        <li>
            <form method="POST" action="{{ route('admin.email-accounts.toggle', $account) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="from" value="{{ $from }}">
                <button type="submit" class="dropdown-item">
                    @if ($account->is_active)
                        <i class="bi bi-pause-circle me-2"></i>Disable
                    @else
                        <i class="bi bi-play-circle me-2"></i>Enable
                    @endif
                </button>
            </form>
        </li>
        <li><hr class="dropdown-divider"></li>
        <li>
            <form method="POST" action="{{ route('admin.email-accounts.destroy', $account) }}"
                  data-confirm="Delete the mailbox {{ $account->email }}? Its mail can no longer be opened. This cannot be undone.">
                @csrf
                @method('DELETE')
                <input type="hidden" name="from" value="{{ $from }}">
                <button type="submit" class="dropdown-item text-danger"><i class="bi bi-trash me-2"></i>Delete</button>
            </form>
        </li>
    </ul>
</div>
