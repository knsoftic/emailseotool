@extends('layouts.admin')

@section('title', 'Edit Plan')

@section('content')
    <div class="page-header">
        <div>
            <h1>{{ $plan->name }}</h1>
            <p>{{ $plan->users_count }} {{ \Illuminate\Support\Str::plural('user', $plan->users_count) }} on this plan.</p>
        </div>
    </div>

    <div class="card" style="max-width: 860px">
        <div class="card-body p-4">
            <form method="POST" action="{{ route('admin.plans.update', $plan) }}">
                @csrf
                @method('PUT')
                @include('admin.plans._form')
            </form>
        </div>
    </div>
@endsection
