{{-- Delivery status of one recipient, from the mail server log. Icon + word, never colour alone. --}}
@switch($status)
    @case(\App\Models\EmailLog::STATUS_SENT)
        <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle"><i class="bi bi-check2-circle me-1"></i>Delivered</span>
        @break
    @case(\App\Models\EmailLog::STATUS_QUEUED)
        <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle"><i class="bi bi-hourglass-split me-1"></i>Trying again</span>
        @break
    @case(\App\Models\EmailLog::STATUS_BOUNCED)
        <span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle"><i class="bi bi-arrow-return-left me-1"></i>Bounced</span>
        @break
    @case(\App\Models\EmailLog::STATUS_FAILED)
        <span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle"><i class="bi bi-x-circle me-1"></i>Failed</span>
        @break
    @default
        <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border"><i class="bi bi-question-circle me-1"></i>{{ ucfirst((string) $status) }}</span>
@endswitch
