@extends('layouts.admin')

@section('title', 'SEO API list')

@section('content')
    <div class="page-header">
        <div>
            <h1>SEO API list</h1>
            <p>APIs for DA, PA, Spam Score and DR, with their free and cheapest plans (as checked on {{ \App\Support\SeoApiCatalog::CHECKED_ON }}; plans can change).
                To use one: open it, press <strong>Start Free Plan</strong> on its Pricing page, then switch it on in
                <a href="{{ route('admin.beta-features.index') }}#rapidapi">Beta Features &gt; RapidAPI sources</a>.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="https://rapidapi.com/developer/apps" target="_blank" rel="noopener noreferrer" class="btn btn-outline-secondary">
                <i class="bi bi-key me-1"></i>My RapidAPI key
            </a>
            <a href="{{ route('admin.beta-features.index') }}#rapidapi" class="btn btn-primary">
                <i class="bi bi-shuffle me-1"></i>RapidAPI sources
            </a>
        </div>
    </div>

    @foreach (\App\Support\SeoApiCatalog::GROUPS as $group => [$title, $icon])
        @continue(! isset($groups[$group]))
        <div class="card mb-3" id="{{ $group }}">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span class="fw-semibold"><i class="bi {{ $icon }} me-1"></i> {{ $title }}</span>
                <span class="small text-body-secondary">{{ $groups[$group]->count() }} {{ $groups[$group]->count() === 1 ? 'API' : 'APIs' }}</span>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>API</th>
                            <th>Gives</th>
                            <th>Free</th>
                            <th>Cheapest paid</th>
                            <th>In Hunario</th>
                            <th class="text-end"><span class="visually-hidden">Links</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($groups[$group] as $api)
                            @php($link = \App\Support\SeoApiCatalog::link($api[2]))
                            @php($provider = $providers[$link] ?? null)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $api[1] }}</div>
                                    @isset($api[6])
                                        <div class="small text-body-secondary">{{ $api[6] }}</div>
                                    @endisset
                                </td>
                                <td class="small">{{ $api[3] }}</td>
                                <td class="small text-nowrap">{{ $api[4] }}</td>
                                <td class="small">{{ $api[5] }}</td>
                                <td class="small">
                                    @if ($provider)
                                        <span @class(['badge rounded-pill', 'text-bg-success' => $provider->enabled, 'text-bg-secondary' => ! $provider->enabled])>
                                            In the checker · {{ $provider->enabled ? 'On' : 'Off' }}
                                        </span>
                                    @elseif ($group === 'other')
                                        <span @class(['badge rounded-pill', 'text-bg-success' => $oprSaved, 'text-bg-secondary' => ! $oprSaved])>
                                            {{ $oprSaved ? 'Key saved' : 'No key yet' }}
                                        </span>
                                    @else
                                        <span class="text-body-tertiary">Not added</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <div class="d-flex flex-wrap justify-content-end gap-1">
                                        <a href="{{ $link }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-box-arrow-up-right me-1"></i>Open
                                        </a>
                                        @if ($pricing = \App\Support\SeoApiCatalog::pricing($api[2]))
                                            <a href="{{ $pricing }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-primary">
                                                <i class="bi bi-tag me-1"></i>Pricing
                                            </a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach

    <p class="small text-body-secondary">
        Not added APIs can be added in Beta Features &gt; RapidAPI sources &gt; "Add another RapidAPI API" with their host and path from the RapidAPI page.
        All of them are run by other people, not by Moz or Ahrefs; scores can be a little old.
    </p>
@endsection
