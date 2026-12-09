@extends('admin.layouts.app')

@section('title', 'Edit Event')
@section('page-title', 'Edit Event')
@section('page-subtitle', $event->name . ' (' . $event->code . ')')

@section('content')
<div class="mb-2 d-flex justify-content-between align-items-center gap-2 flex-wrap">
    <a href="{{ request()->query('redirect') === 'show' ? route('admin.events.show', $event) : route('admin.events.index') }}" class="btn btn-sm btn-light border">
        <i class="bi bi-arrow-left me-1"></i> Back
    </a>
    <a href="{{ route('admin.events.show', $event) }}" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-eye me-1"></i> View Event &amp; QR
    </a>
</div>

<form method="POST" action="{{ route('admin.events.update', $event) }}" id="eventForm" novalidate>
    @csrf
    @method('PUT')
    @if (request()->query('redirect') === 'show')
        <input type="hidden" name="_redirect_to" value="show">
    @endif

    @include('admin.events._form', [
        'cardTitle' => 'Edit Event Details',
        'submitLabel' => 'Update Event',
    ])
</form>
@endsection
