@extends('admin.layouts.app')

@section('title', $event->name . ' - Sales Analytics')
@section('page-title', 'Event Sales Analytics & Reports')
@section('page-subtitle', $event->name . ' (' . $event->code . ') • ' . $event->place)

@section('content')
@include('admin.events._nav_banner', ['activeTab' => 'sales-analytics'])

<!-- Filters -->
<div class="saas-card mb-2">
    <div class="saas-card-body py-3">
        <form method="GET" action="{{ route('admin.events.sales-analytics', $event) }}" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-medium mb-1">Start Date</label>
                <input type="date" name="start_date" value="{{ $startDate }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-medium mb-1">End Date</label>
                <input type="date" name="end_date" value="{{ $endDate }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-medium mb-1">Payment Status</label>
                <select name="payment_status" class="form-select form-select-sm">
                    <option value="all" {{ $paymentStatus === 'all' ? 'selected' : '' }}>All Statuses</option>
                    @foreach (\App\Models\Payment::STATUSES as $k => $label)
                        <option value="{{ $k }}" {{ $paymentStatus === $k ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary">Apply</button>
                <a href="{{ route('admin.events.sales-analytics', $event) }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

@include('admin.analytics._sales_content')
@endsection
