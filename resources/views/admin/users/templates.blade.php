@extends('layouts.admin')

@section('title', $user->name.' · Templates')

@section('content')
    @include('admin.users._marketing-header', ['title' => 'Templates'])

    <div class="card">
        @if ($templates->isEmpty())
            <div class="empty-state"><i class="bi bi-file-earmark-richtext"></i>{{ $user->name }} has not made any templates yet.</div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Name</th><th>Subject</th><th>Last changed</th><th class="text-end">Open</th></tr></thead>
                    <tbody>
                        @foreach ($templates as $template)
                            <tr>
                                <td class="fw-semibold text-break">{{ $template->name }}</td>
                                <td class="text-break">{{ $template->subject }}</td>
                                <td class="small text-body-secondary text-nowrap">{{ \App\Support\Format::local($template->updated_at)->format('d M Y, H:i') }}</td>
                                <td class="text-end">
                                    <a href="{{ route('admin.users.templates.show', [$user, $template]) }}" class="btn btn-sm btn-outline-secondary">
                                        <i class="bi bi-eye me-1"></i> View
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($templates->hasPages())
                <div class="card-body border-top">{{ $templates->links() }}</div>
            @endif
        @endif
    </div>
@endsection
