@extends('layouts.admin')

@section('title', $template->name.' · '.$user->name)

@section('content')
    @include('admin.users._marketing-header', ['title' => $template->name])

    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between gap-2">
            <span><i class="bi bi-eye me-1"></i> Preview with sample data</span>
            <span class="small text-body-secondary fw-normal">Created {{ \App\Support\Format::local($template->created_at)->format('d M Y, H:i') }} · last changed {{ \App\Support\Format::local($template->updated_at)->format('d M Y, H:i') }}</span>
        </div>
        <div class="card-body">
            <iframe src="{{ route('admin.users.templates.preview', [$user, $template]) }}" title="Preview of {{ $template->name }}"
                    sandbox="allow-same-origin" data-mail-frame class="w-100 border rounded" style="min-height: 320px"></iframe>
            <div class="small text-body-secondary mt-2">Placeholders such as @{{name}} are filled with sample values; each contact gets their own when the email is sent.</div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        // Fit the frame to the email (the frame is same-origin, scripts never run inside it).
        document.querySelectorAll('[data-mail-frame]').forEach(function (frame) {
            frame.addEventListener('load', function () {
                try { frame.style.height = (frame.contentDocument.documentElement.scrollHeight + 4) + 'px'; } catch (e) {}
            });
        });
    </script>
@endpush
