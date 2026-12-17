{{-- Inbox and unread count of one mailbox, as last synced from the mail server. --}}
@if ($account->inbox_messages === null)
    <span class="text-body-secondary">—</span>
@else
    {{ number_format($account->inbox_messages) }}
    @if ($account->inbox_unread)
        <span class="badge rounded-pill bg-primary">{{ number_format($account->inbox_unread) }} unread</span>
    @endif
@endif
