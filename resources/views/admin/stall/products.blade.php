@extends('admin.layouts.app')

@section('title', 'Stall Products')
@section('page-title', $currentEvent ? ($currentEvent->name . ' — Stall Products') : 'Stall Products')
@section('page-subtitle', $currentEvent ? ($currentEvent->place . ' • ' . $currentEvent->code . ' • Manage In Stock / Out of Stock availability') : 'Manage product stock availability for your assigned stall')

@section('content')
@if (! $currentEvent)
    <div class="saas-card">
        <div class="saas-card-body text-center py-5">
            <i class="bi bi-box-seam fs-1 text-secondary"></i>
            <h3 class="h5 fw-bold mt-3">No Active Event Assigned</h3>
            <p class="text-secondary small mb-0">
                No stall event is currently assigned to your account. Please ask your Administrator to assign a stall first.
            </p>
        </div>
    </div>
@else
    <!-- Stock Summary Strip -->
    <div class="row g-2 mb-3">
        <div class="col-4">
            <div class="kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="kpi-label">Menu Items</div>
                        <div class="kpi-value mt-1">{{ number_format($totalCount) }}</div>
                    </div>
                    <div class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-box-seam"></i></div>
                </div>
            </div>
        </div>
        <div class="col-4">
            <div class="kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="kpi-label">In Stock</div>
                        <div class="kpi-value mt-1 text-success">{{ number_format($inStockCount) }}</div>
                    </div>
                    <div class="kpi-icon bg-success-subtle text-success"><i class="bi bi-check-circle"></i></div>
                </div>
            </div>
        </div>
        <div class="col-4">
            <div class="kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="kpi-label">Out of Stock</div>
                        <div class="kpi-value mt-1 text-danger">{{ number_format($outOfStockCount) }}</div>
                    </div>
                    <div class="kpi-icon bg-danger-subtle text-danger"><i class="bi bi-x-circle"></i></div>
                </div>
            </div>
        </div>
    </div>

    <div class="saas-card">
        <div class="saas-card-header flex-wrap gap-3">
            <div class="d-flex justify-content-between align-items-center w-100 flex-wrap gap-2">
                <div>
                    <h3 class="h6 fw-bold mb-0">Stall Menu Stock</h3>
                    <div class="text-secondary" style="font-size: 0.76rem;">
                        Click the Stock Status badge to mark an item In Stock or Out of Stock on the QR menu for <strong>{{ $currentEvent->name }}</strong>.
                    </div>
                </div>
                <a href="{{ route('admin.stall.counter') }}" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-display me-1"></i> Back to Spot Counter
                </a>
            </div>

            <form method="GET" action="{{ route('admin.stall.products.index') }}" class="row g-2 align-items-end w-100">
                <div class="col-md-4">
                    <label class="form-label small fw-medium mb-1">Search</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white"><i class="bi bi-search text-secondary"></i></span>
                        <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="Search product name or description...">
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-medium mb-1">Stall / Event</label>
                    <select name="event_id" class="form-select form-select-sm" data-searchable-select data-search-placeholder="Search events...">
                        @foreach ($events as $ev)
                            <option value="{{ $ev->id }}" data-search-text="{{ $ev->name }} {{ $ev->place }} {{ $ev->code ?? '' }}" {{ (string) $currentEvent->id === (string) $ev->id ? 'selected' : '' }}>
                                {{ $ev->name }} ({{ $ev->place }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-medium mb-1">Stock Status</label>
                    <select name="stock_status" class="form-select form-select-sm">
                        <option value="">All Stock Status</option>
                        <option value="{{ \App\Models\Product::STOCK_IN_STOCK }}" {{ $stockStatus === \App\Models\Product::STOCK_IN_STOCK ? 'selected' : '' }}>In Stock</option>
                        <option value="{{ \App\Models\Product::STOCK_OUT_OF_STOCK }}" {{ $stockStatus === \App\Models\Product::STOCK_OUT_OF_STOCK ? 'selected' : '' }}>Out of Stock</option>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary flex-fill">Filter</button>
                    <a href="{{ route('admin.stall.products.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Image</th>
                        <th>Product Name</th>
                        <th>Price</th>
                        <th>GST</th>
                        <th>Discount</th>
                        <th>Stock Status</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($products as $product)
                        @php
                            $isEventInStock = ($product->pivot->stock_status ?? \App\Models\Product::STOCK_IN_STOCK) === \App\Models\Product::STOCK_IN_STOCK;
                            $nextLabel = $isEventInStock ? 'Out of Stock' : 'In Stock';
                        @endphp
                        <tr>
                            <td>
                                @if ($product->image_url)
                                    <img src="{{ $product->image_url }}" alt="{{ $product->name }}" class="product-thumb">
                                @else
                                    <div class="product-thumb-placeholder"><i class="bi bi-image"></i></div>
                                @endif
                            </td>
                            <td>
                                <div class="fw-semibold">{{ $product->name }}</div>
                                @if ($product->description)
                                    <div class="text-secondary text-truncate" style="max-width: 300px; font-size: 0.74rem;">
                                        {{ $product->description }}
                                    </div>
                                @endif
                            </td>
                            <td class="fw-semibold">{{ $currencySymbol }}{{ number_format((float) $product->price, 2) }}</td>
                            <td>{{ number_format((float) $product->gst_percentage, 2) }}%</td>
                            <td>{{ number_format((float) $product->discount_percentage, 2) }}%</td>
                            <td>
                                @if ($isEventInStock)
                                    <span class="badge-soft badge-soft-success">
                                        <i class="bi bi-check-circle-fill"></i> In Stock
                                    </span>
                                @else
                                    <span class="badge-soft badge-soft-danger">
                                        <i class="bi bi-x-circle-fill"></i> Out of Stock
                                    </span>
                                @endif
                            </td>
                            <td class="text-end">
                                <form
                                    method="POST"
                                    action="{{ route('admin.stall.products.toggle-stock', [$currentEvent, $product]) }}"
                                    class="d-inline"
                                    data-confirm="Are you sure you want to mark '{{ $product->name }}' as {{ $nextLabel }} for '{{ $currentEvent->name }}'?"
                                    data-confirm-title="Update Stock Status"
                                    data-confirm-btn="Mark {{ $nextLabel }}"
                                    data-confirm-btn-class="{{ $isEventInStock ? 'btn-danger' : 'btn-success' }}"
                                >
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn btn-sm btn-icon btn-outline-primary" title="Update stock to {{ $nextLabel }}" aria-label="Update stock status for {{ $product->name }}">
                                        <i class="bi bi-arrow-repeat"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-5 text-secondary">
                                No products found for this stall.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($products instanceof \Illuminate\Pagination\AbstractPaginator && $products->hasPages())
            <div class="saas-card-body border-top py-3">
                {{ $products->links() }}
            </div>
        @endif
    </div>
@endif
@endsection
