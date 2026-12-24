@extends('layouts.user')

@section('title', 'Templates')

@section('content')
    <div class="page-header">
        <div>
            <h1>Templates</h1>
            <p>Reusable emails. Placeholders like <code>@{{name}}</code> are filled in from each contact.</p>
        </div>
        <a href="{{ route('marketing.templates.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i> New template
        </a>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Subject</th>
                        <th>Last changed</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($templates as $template)
                        <tr>
                            <td class="fw-semibold">
                                <a href="{{ route('marketing.templates.edit', $template) }}" class="text-decoration-none">{{ $template->name }}</a>
                                @if ($template->sharedBy)
                                    <div class="small fw-normal text-body-secondary"><i class="bi bi-share"></i> Shared by {{ $template->sharedBy->name }}</div>
                                @endif
                            </td>
                            <td class="text-body-secondary text-break">{{ $template->subject }}</td>
                            <td class="text-nowrap small text-body-secondary">
                                {{ auth()->user()->localTime($template->updated_at)->format('d M Y, H:i') }}
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('marketing.templates.edit', $template) }}" class="btn btn-sm btn-outline-secondary">
                                    <i class="bi bi-pencil me-1"></i> Edit
                                </a>
                                <form method="POST" action="{{ route('marketing.templates.destroy', $template) }}" class="d-inline"
                                      data-confirm="Delete the template {{ $template->name }}? This cannot be undone.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete {{ $template->name }}">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">
                                <div class="empty-state">
                                    <i class="bi bi-file-earmark-richtext"></i>
                                    No templates yet. <a href="{{ route('marketing.templates.create') }}">Write the first one</a>.
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($templates->hasPages())
            <div class="card-body border-top">{{ $templates->links() }}</div>
        @endif
    </div>
@endsection
