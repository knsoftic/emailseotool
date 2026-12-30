{{--
    An opened email: subject, addresses, content, attachments and delivery results.
    Expects $message, $subject, $current, $role, $files, $body, $showImages, $deliveries, $user (whose
    time zone counts) and $fileUrl (attachment => address). With $composeArgs also the reply buttons.
--}}
<h2 class="h4 mb-3 text-break">
    {{ $subject }}
    @if ($current)<span class="badge bg-body-tertiary text-body border fw-normal fs-6 align-middle">{{ $current->label() }}</span>@endif
</h2>

<div class="d-flex flex-wrap gap-3 align-items-start mb-3">
    <x-avatar :name="$message->fromName !== '' ? $message->fromName : $message->fromEmail" />
    <div class="min-w-0 flex-grow-1" style="flex-basis: 60%">
        <div class="text-break">
            <strong>{{ $message->fromName !== '' ? $message->fromName : $message->fromEmail }}</strong>
            @if ($message->fromName !== '')<span class="mail-meta">&lt;{{ $message->fromEmail }}&gt;</span>@endif
        </div>
        <div class="mail-meta text-break">
            @if ($message->to !== [])<div>To: {{ \App\Services\Webmail\MailMessage::addressList($message->to) }}</div>@endif
            @if ($message->cc !== [])<div>Cc: {{ \App\Services\Webmail\MailMessage::addressList($message->cc) }}</div>@endif
            @if ($message->bcc !== [])<div>Bcc: {{ \App\Services\Webmail\MailMessage::addressList($message->bcc) }}</div>@endif
            @if ($message->replyTo !== [] && strtolower($message->replyTo[0]['email']) !== strtolower($message->fromEmail))
                <div>Reply to: {{ \App\Services\Webmail\MailMessage::addressList($message->replyTo) }}</div>
            @endif
        </div>
    </div>
    <div class="mail-meta text-sm-end text-nowrap ms-sm-auto">
        @if ($message->date)
            <time datetime="{{ $message->date->toIso8601String() }}">{{ $user->localTime($message->date)->format('D, j M Y, H:i') }}</time>
        @endif
        @if ($files !== [])
            <div><i class="bi bi-paperclip"></i> {{ count($files) }}</div>
        @endif
    </div>
</div>

@isset($composeArgs)
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('mail.compose', $composeArgs('reply')) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-reply me-1"></i> Reply</a>
        @if ($recipientCount > 1)
            <a href="{{ route('mail.compose', $composeArgs('replyall')) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-reply-all me-1"></i> Reply all</a>
        @endif
        <a href="{{ route('mail.compose', $composeArgs('forward')) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-forward me-1"></i> Forward</a>
    </div>
@endisset

@if ($role === 'spam')
    <div class="alert alert-warning small py-2"><i class="bi bi-exclamation-triangle me-1"></i> This email is in Spam. Be careful with its links and attachments.</div>
@endif

@if ($body['hasRemoteContent'] && ! $showImages)
    <div class="alert alert-light border small py-2 d-flex flex-wrap align-items-center gap-2">
        <i class="bi bi-image"></i>
        <span>Pictures from the internet are hidden to protect your privacy (the sender can see when they load).</span>
        <a href="{{ request()->fullUrlWithQuery(['images' => 1]) }}" class="ms-auto">Show pictures</a>
    </div>
@endif

{{-- The email itself: cleaned HTML in a sandbox (no scripts, no forms). --}}
<iframe class="mail-body-frame border rounded" title="Email content" data-mail-frame
        sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"
        srcdoc="{{ $body['document'] }}"></iframe>

@if ($files !== [])
    <h3 class="h6 mt-4 mb-2">{{ count($files) === 1 ? '1 attachment' : count($files).' attachments' }}</h3>
    <div class="d-flex flex-wrap gap-2">
        @foreach ($files as $file)
            @php($download = $fileUrl($file))
            <div class="mail-attachment">
                <i class="bi {{ $file->icon() }}"></i>
                <div class="min-w-0 flex-grow-1">
                    <div class="text-truncate small fw-semibold" title="{{ $file->filename }}">{{ $file->filename }}</div>
                    <div class="small text-body-secondary">{{ \App\Support\Format::bytes($file->size) }}</div>
                </div>
                @if ($file->isImage())
                    <a href="{{ $download }}&inline=1" target="_blank" rel="noopener" class="btn btn-sm btn-link px-1" title="View"><i class="bi bi-eye"></i><span class="visually-hidden">View {{ $file->filename }}</span></a>
                @endif
                <a href="{{ $download }}" class="btn btn-sm btn-link px-1" title="Download"><i class="bi bi-download"></i><span class="visually-hidden">Download {{ $file->filename }}</span></a>
            </div>
        @endforeach
    </div>
@endif

@if ($deliveries !== null)
    <h3 class="h6 mt-4 mb-2"><i class="bi bi-truck me-1"></i> Delivery</h3>
    @if ($deliveries->isEmpty())
        <p class="small text-body-secondary mb-0">
            No delivery result yet. The mail server log is read every minute; open this email again shortly.
        </p>
    @else
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Recipient</th><th>Status</th><th>Mail server answer</th><th>Time</th></tr></thead>
                <tbody>
                    @foreach ($deliveries as $log)
                        <tr>
                            <td class="text-break">{{ $log->to_email }}</td>
                            <td>@include('user.mail.partials.delivery-status', ['status' => $log->status])</td>
                            <td class="small text-break">{{ $log->smtp_response }}</td>
                            <td class="small text-nowrap">{{ $user->localTime($log->updated_at)->format('j M, H:i') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endif
