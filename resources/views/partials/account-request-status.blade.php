{{-- Status of an account request: @include('partials.account-request-status', ['status' => $request->status]) --}}
@switch($status)
    @case(\App\Models\AccountRequest::APPROVED)
        <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle"><i class="bi bi-check-circle me-1"></i>Approved</span>
        @break
    @case(\App\Models\AccountRequest::REJECTED)
        <span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle"><i class="bi bi-x-circle me-1"></i>Rejected</span>
        @break
    @default
        <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle"><i class="bi bi-hourglass-split me-1"></i>Pending</span>
@endswitch
