@extends('admin.layouts.app')

@section('title', 'Sales Analytics')
@section('page-title', 'Sales Analytics & Reports')
@section('page-subtitle', 'Net revenue from verified payments (accounting for refunds), GST, discounts, and exports')

@section('content')
<!-- Filters -->
<div class="saas-card mb-2">
    <div class="saas-card-body py-3">
        <form method="GET" action="{{ route('admin.analytics.sales') }}" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-medium mb-1">Event / City</label>
                <select name="event_id" class="form-select form-select-sm" data-searchable-select data-search-placeholder="Search events...">
                    @if (! $isStallHandler)
                        <option value="" data-search-text="all events combined">All Events (Combined)</option>
                    @endif
                    @foreach ($events as $ev)
                        <option value="{{ $ev->id }}" data-search-text="{{ $ev->name }} {{ $ev->place }} {{ $ev->code ?? '' }}" {{ (string) $selectedEventId === (string) $ev->id ? 'selected' : '' }}>
                            {{ $ev->name }} ({{ $ev->place }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-medium mb-1">Start Date</label>
                <input type="date" name="start_date" value="{{ $startDate }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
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
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary">Apply</button>
                <a href="{{ route('admin.analytics.sales') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

@include('admin.analytics._sales_content')
@endsection
