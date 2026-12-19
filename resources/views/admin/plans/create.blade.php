@extends('layouts.admin')

@section('title', 'New Plan')

@section('content')
    <div class="page-header">
        <div>
            <h1>New plan</h1>
            <p>After saving, give it to users on their page.</p>
        </div>
    </div>

    <div class="card" style="max-width: 860px">
        <div class="card-body p-4">
            <form method="POST" action="{{ route('admin.plans.store') }}">
                @csrf
                @include('admin.plans._form')
            </form>
        </div>
    </div>
@endsection
