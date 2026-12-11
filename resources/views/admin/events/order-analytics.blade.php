@extends('admin.layouts.app')

@section('title', $event->name . ' - Order Analytics')
@section('page-title', 'Event Order Analytics')
@section('page-subtitle', $event->name . ' (' . $event->code . ') • ' . $event->place)

@section('content')
@include('admin.events._nav_banner', ['activeTab' => 'order-analytics'])

<!-- Date Range Filter -->
<div class="saas-card mb-2">
    <div class="saas-card-body py-3">
        <form method="GET" action="{{ route('admin.events.order-analytics', $event) }}" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-medium mb-1">Start Date</label>
                <input type="date" name="start_date" value="{{ $startDate }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-medium mb-1">End Date</label>
                <input type="date" name="end_date" value="{{ $endDate }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary">Apply Range</button>
                <a href="{{ route('admin.events.order-analytics', $event) }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

@include('admin.analytics._orders_content')
@endsection
