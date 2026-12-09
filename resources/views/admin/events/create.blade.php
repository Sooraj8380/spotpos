@extends('admin.layouts.app')

@section('title', 'Add Event')
@section('page-title', 'Add New Event')
@section('page-subtitle', 'Create an event, select stall products, and generate its QR code')

@section('content')
<div class="mb-2">
    <a href="{{ route('admin.events.index') }}" class="btn btn-sm btn-light border">
        <i class="bi bi-arrow-left me-1"></i> Back to Events
    </a>
</div>

<form method="POST" action="{{ route('admin.events.store') }}" id="eventForm" novalidate>
    @csrf
    @include('admin.events._form', [
        'cardTitle' => 'Add New Event',
        'submitLabel' => 'Create Event & Generate QR',
    ])
</form>
@endsection
