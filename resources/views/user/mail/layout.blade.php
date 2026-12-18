@extends('layouts.user')

{{--
    Webmail frame: mailbox switcher, Compose, folders on the left; the page on the right.
    Needs: $account, $accounts, $folders (list<FolderInfo>), $folder (current path or @starred).
--}}

@section('content')
    @php
        $starred = \App\Http\Controllers\User\WebmailController::STARRED;
        $roleFolders = array_values(array_filter($folders, fn ($f) => $f->role !== null));
        $customFolders = array_values(array_filter($folders, fn ($f) => $f->role === null));
        $isCurrent = fn ($f) => $f->path === $folder || (strtoupper($folder) === 'INBOX' && $f->role === 'inbox');
    @endphp

    {{-- Phones and tablets: mailbox and folder pickers above the page. --}}
    <div class="d-lg-none d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('mail.compose', $account->id) }}" class="btn btn-primary"><i class="bi bi-pencil-square me-1"></i> Compose</a>
        @if ($folders !== [])
            <select class="form-select w-auto flex-grow-1" aria-label="Folder" onchange="location.href=this.value">
                @foreach ($roleFolders as $f)
                    <option value="{{ route('mail.index', [$account->id, 'folder' => $f->path]) }}" @selected($isCurrent($f))>
                        {{ $f->label() }}{{ $f->unread ? ' ('.$f->unread.')' : '' }}
                    </option>
                    @if ($f->role === 'inbox')
                        <option value="{{ route('mail.index', [$account->id, 'folder' => $starred]) }}" @selected($folder === $starred)>Starred</option>
                    @endif
                @endforeach
                @foreach ($customFolders as $f)
                    <option value="{{ route('mail.index', [$account->id, 'folder' => $f->path]) }}" @selected($isCurrent($f))>{{ $f->label() }}{{ $f->unread ? ' ('.$f->unread.')' : '' }}</option>
                @endforeach
            </select>
        @endif
        @if ($accounts->count() > 1)
            <select class="form-select w-auto" aria-label="Mailbox" onchange="location.href=this.value">
                @foreach ($accounts as $a)
                    <option value="{{ route('mail.index', $a->id) }}" @selected($a->id === $account->id)>{{ $a->email }}</option>
                @endforeach
            </select>
        @endif
    </div>

    <div class="mail-shell">
        <aside class="mail-side" aria-label="Mail folders">
            @if ($accounts->count() > 1)
                <div class="dropdown mb-2">
                    <button class="btn btn-outline-secondary w-100 text-start text-truncate dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-envelope-at me-1"></i> {{ $account->email }}
                    </button>
                    <ul class="dropdown-menu w-100">
                        @foreach ($accounts as $a)
                            <li><a @class(['dropdown-item text-truncate', 'active' => $a->id === $account->id]) href="{{ route('mail.index', $a->id) }}">{{ $a->email }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @else
                <div class="small text-body-secondary text-truncate mb-2 px-1" title="{{ $account->email }}"><i class="bi bi-envelope-at me-1"></i>{{ $account->email }}</div>
            @endif

            <a href="{{ route('mail.compose', $account->id) }}" class="btn btn-primary w-100 mb-3"><i class="bi bi-pencil-square me-1"></i> Compose</a>

            @if ($folders !== [])
                <nav class="d-grid gap-1">
                    @foreach ($roleFolders as $f)
                        <a href="{{ route('mail.index', [$account->id, 'folder' => $f->path]) }}" @class(['mail-folder', 'active' => $isCurrent($f)])>
                            <i class="bi {{ $f->icon() }}"></i> {{ $f->label() }}
                            @if ($f->role === 'drafts' && $f->total)
                                <span class="count text-body-secondary">{{ $f->total }}</span>
                            @elseif ($f->unread && ! in_array($f->role, ['sent', 'trash'], true))
                                <span class="count">{{ $f->unread }}</span>
                            @endif
                        </a>
                        @if ($f->role === 'inbox')
                            <a href="{{ route('mail.index', [$account->id, 'folder' => $starred]) }}" @class(['mail-folder', 'active' => $folder === $starred])>
                                <i class="bi bi-star"></i> Starred
                            </a>
                        @endif
                    @endforeach

                    <div class="d-flex align-items-center justify-content-between mt-3 mb-1 px-2">
                        <span class="sidebar-label p-0 m-0">Folders</span>
                        <button type="button" class="btn btn-sm btn-link p-0" data-bs-toggle="collapse" data-bs-target="#new-folder" aria-expanded="false" title="New folder">
                            <i class="bi bi-plus-lg"></i><span class="visually-hidden">New folder</span>
                        </button>
                    </div>
                    <form method="POST" action="{{ route('mail.folders.store', $account->id) }}" @class(['collapse', 'show' => $errors->has('name')]) id="new-folder">
                        @csrf
                        <div class="input-group input-group-sm mb-2">
                            <input type="text" name="name" class="form-control" placeholder="Folder name" maxlength="40" required aria-label="New folder name">
                            <button class="btn btn-primary" type="submit">Add</button>
                        </div>
                    </form>

                    @forelse ($customFolders as $f)
                        <div class="mail-folder-row">
                            <a href="{{ route('mail.index', [$account->id, 'folder' => $f->path]) }}" @class(['mail-folder', 'active' => $isCurrent($f)])>
                                <i class="bi {{ $f->icon() }}"></i> <span class="text-truncate">{{ $f->label() }}</span>
                                @if ($f->unread)
                                    <span class="count">{{ $f->unread }}</span>
                                @endif
                            </a>
                            <div class="dropdown">
                                <button class="btn btn-sm btn-link text-body-secondary dropdown-toggle px-1" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Folder options">
                                    <i class="bi bi-three-dots-vertical"></i><span class="visually-hidden">Options for {{ $f->label() }}</span>
                                </button>
                                <div class="dropdown-menu dropdown-menu-end p-2" style="min-width: 240px">
                                    <form method="POST" action="{{ route('mail.folders.update', $account->id) }}" class="mb-2">
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="path" value="{{ $f->path }}">
                                        <label class="form-label small mb-1">Rename</label>
                                        <div class="input-group input-group-sm">
                                            <input type="text" name="name" class="form-control" value="{{ $f->label() }}" maxlength="40" required>
                                            <button class="btn btn-outline-primary" type="submit">Save</button>
                                        </div>
                                    </form>
                                    <form method="POST" action="{{ route('mail.folders.destroy', $account->id) }}"
                                          data-confirm="Delete the folder &quot;{{ $f->label() }}&quot; and its {{ $f->total }} email(s)? This cannot be undone.">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="path" value="{{ $f->path }}">
                                        <button type="submit" class="btn btn-sm btn-outline-danger w-100"><i class="bi bi-trash me-1"></i> Delete folder</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="small text-body-secondary px-2">No folders of your own yet.</div>
                    @endforelse
                </nav>
            @endif
        </aside>

        <section class="min-w-0">
            @if (! empty($error))
                <div class="alert alert-danger d-flex gap-2 align-items-start" role="alert">
                    <i class="bi bi-exclamation-triangle-fill mt-1"></i>
                    <div>{{ $error }}</div>
                </div>
            @endif
            @if ($errors->has('name'))
                <div class="alert alert-danger" role="alert">{{ $errors->first('name') }}</div>
            @endif

            @yield('mail')
        </section>
    </div>
@endsection
