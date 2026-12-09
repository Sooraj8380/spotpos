@extends('admin.layouts.app')

@section('title', $product->name)
@section('page-title', 'Product Details')
@section('page-subtitle', 'Pricing breakdown, stock availability, and sales summary for ' . $product->name)

@section('content')
@php($pricing = $product->calculateUnitPricing())

<div class="row g-3">
    <!-- Left Column: Media, Metadata & Quick Actions -->
    <div class="col-lg-4">
        <div class="saas-card h-100">
            <div class="saas-card-body">
                <div class="rounded-3 border bg-light d-flex align-items-center justify-content-center overflow-hidden mb-3" style="height: 230px;">
                    @if ($product->image_url)
                        <img src="{{ $product->image_url }}" alt="{{ $product->name }}" class="w-100 h-100" style="object-fit: cover;">
                    @else
                        <div class="text-center text-secondary px-3">
                            <div class="kpi-icon bg-white border text-secondary mx-auto mb-2" style="width: 52px; height: 52px;">
                                <i class="bi bi-image fs-4"></i>
                            </div>
                            <div class="small fw-medium">No image uploaded</div>
                            <div style="font-size: 0.74rem;" class="text-muted">Upload one from Edit Product</div>
                        </div>
                    @endif
                </div>

                <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                    <div>
                        <h3 class="h5 fw-bold mb-1">{{ $product->name }}</h3>
                        <div class="font-monospace text-secondary" style="font-size: 0.75rem;">{{ $product->slug }}</div>
                    </div>
                    @if ($product->isInStock())
                        <span class="badge-soft badge-soft-success flex-shrink-0">
                            <i class="bi bi-check-circle-fill"></i> In Stock
                        </span>
                    @else
                        <span class="badge-soft badge-soft-danger flex-shrink-0">
                            <i class="bi bi-x-circle-fill"></i> Out of Stock
                        </span>
                    @endif
                </div>

                <div class="border-top pt-3 mt-3 d-flex flex-column gap-2 small">
                    <div class="d-flex justify-content-between">
                        <span class="text-secondary">Product ID</span>
                        <span class="fw-semibold font-monospace">#{{ $product->id }}</span>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-secondary">Menu Sort Order</span>
                        <span class="fw-semibold">{{ $product->sort_order ?? 0 }}</span>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-secondary">Created</span>
                        <span class="fw-medium">{{ $product->created_at?->format('d M Y, h:i A') ?? '—' }}</span>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-secondary">Last Updated</span>
                        <span class="fw-medium">{{ $product->updated_at?->format('d M Y, h:i A') ?? '—' }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: KPIs, Pricing Breakdown, Description & Quick Actions -->
    <div class="col-lg-8">
        <div class="row g-3 mb-3">
            <div class="col-sm-4">
                <div class="kpi-card">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Selling Price</div>
                            <div class="kpi-value mt-1 text-success">{{ $currencySymbol }}{{ number_format($pricing['final_unit_price'], 2) }}</div>
                            <div class="text-secondary mt-1" style="font-size: 0.74rem;">Incl. {{ number_format((float) $product->gst_percentage, 2) }}% GST</div>
                        </div>
                        <div class="kpi-icon bg-success-subtle text-success"><i class="bi bi-tag"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-sm-4">
                <div class="kpi-card">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Units Sold</div>
                            <div class="kpi-value mt-1">{{ number_format($unitsSold) }}</div>
                            <div class="text-secondary mt-1" style="font-size: 0.74rem;">Across {{ number_format($ordersCount) }} {{ \Illuminate\Support\Str::plural('order', $ordersCount) }}</div>
                        </div>
                        <div class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-bag-check"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-sm-4">
                <div class="kpi-card">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Billed Revenue</div>
                            <div class="kpi-value mt-1">{{ $currencySymbol }}{{ number_format($totalRevenue, 2) }}</div>
                            <div class="text-secondary mt-1" style="font-size: 0.74rem;">Total order line value</div>
                        </div>
                        <div class="kpi-icon bg-info-subtle text-info"><i class="bi bi-currency-rupee"></i></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="saas-card mb-3">
            <div class="saas-card-header">
                <h3 class="h6 fw-bold mb-0"><i class="bi bi-calculator me-2 text-primary"></i>Pricing &amp; Tax Breakdown</h3>
                <span class="badge-soft badge-soft-success">Final Unit Total: {{ $currencySymbol }}{{ number_format($pricing['final_unit_price'], 2) }}</span>
            </div>
            <div class="saas-card-body">
                <div class="row g-2">
                    <div class="col-6 col-md-3">
                        <div class="p-3 bg-light border rounded-3 h-100">
                            <div class="text-secondary" style="font-size: 0.74rem;">Base Price</div>
                            <div class="fw-bold fs-6 mt-1">{{ $currencySymbol }}{{ number_format($pricing['unit_price'], 2) }}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-3 bg-light border rounded-3 h-100">
                            <div class="text-secondary" style="font-size: 0.74rem;">Discount ({{ number_format((float) $product->discount_percentage, 2) }}%)</div>
                            <div class="fw-bold fs-6 mt-1 text-danger">-{{ $currencySymbol }}{{ number_format($pricing['discount_amount'], 2) }}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-3 bg-light border rounded-3 h-100">
                            <div class="text-secondary" style="font-size: 0.74rem;">Taxable Value</div>
                            <div class="fw-bold fs-6 mt-1">{{ $currencySymbol }}{{ number_format($pricing['taxable_amount'], 2) }}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-3 bg-light border rounded-3 h-100">
                            <div class="text-secondary" style="font-size: 0.74rem;">GST ({{ number_format((float) $product->gst_percentage, 2) }}%)</div>
                            <div class="fw-bold fs-6 mt-1 text-primary">+{{ $currencySymbol }}{{ number_format($pricing['gst_amount'], 2) }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="saas-card mb-3">
            <div class="saas-card-header">
                <h3 class="h6 fw-bold mb-0"><i class="bi bi-card-text me-2 text-primary"></i>Product Description</h3>
            </div>
            <div class="saas-card-body">
                @if ($product->description)
                    <p class="mb-0 text-dark" style="line-height: 1.65;">{{ $product->description }}</p>
                @else
                    <p class="mb-0 text-secondary fst-italic">No description provided for this menu item.</p>
                @endif
            </div>
        </div>

        <div class="saas-card">
            <div class="saas-card-header">
                <h3 class="h6 fw-bold mb-0"><i class="bi bi-lightning-charge-fill me-2 text-primary"></i>Quick Actions</h3>
                <a href="{{ route('admin.products.index') }}" class="btn btn-sm btn-light border">
                    <i class="bi bi-arrow-left me-1"></i> Back to Products
                </a>
            </div>
            <div class="saas-card-body">
                <div class="row g-2">
                    <div class="col-md-4">
                        <form method="POST" action="{{ route('admin.products.toggle-stock', $product) }}" class="h-100">
                            @csrf
                            @method('PATCH')
                            @if ($product->isInStock())
                                <button type="submit" class="quick-action-tile tile-warning">
                                    <span class="quick-action-icon bg-warning-subtle text-warning">
                                        <i class="bi bi-slash-circle"></i>
                                    </span>
                                    <span class="min-w-0">
                                        <span class="d-block fw-semibold small text-dark">Mark Out of Stock</span>
                                        <span class="d-block text-secondary" style="font-size: 0.74rem;">Pause menu ordering</span>
                                    </span>
                                </button>
                            @else
                                <button type="submit" class="quick-action-tile tile-success">
                                    <span class="quick-action-icon bg-success-subtle text-success">
                                        <i class="bi bi-check-circle"></i>
                                    </span>
                                    <span class="min-w-0">
                                        <span class="d-block fw-semibold small text-dark">Mark In Stock</span>
                                        <span class="d-block text-secondary" style="font-size: 0.74rem;">Resume menu ordering</span>
                                    </span>
                                </button>
                            @endif
                        </form>
                    </div>

                    <div class="col-md-4">
                        <a href="{{ route('admin.products.edit', $product) }}" class="quick-action-tile tile-primary">
                            <span class="quick-action-icon bg-primary-subtle text-primary">
                                <i class="bi bi-pencil-square"></i>
                            </span>
                            <span class="min-w-0">
                                <span class="d-block fw-semibold small text-dark">Edit Details</span>
                                <span class="d-block text-secondary" style="font-size: 0.74rem;">Pricing, GST &amp; image</span>
                            </span>
                        </a>
                    </div>

                    <div class="col-md-4">
                        @if ($ordersCount > 0)
                            <button type="button" class="quick-action-tile disabled" disabled title="Cannot delete because this product is linked to {{ $ordersCount }} {{ \Illuminate\Support\Str::plural('order', $ordersCount) }}.">
                                <span class="quick-action-icon bg-secondary-subtle text-secondary">
                                    <i class="bi bi-lock-fill"></i>
                                </span>
                                <span class="min-w-0">
                                    <span class="d-block fw-semibold small text-secondary">Delete Locked</span>
                                    <span class="d-block text-secondary" style="font-size: 0.74rem;">Linked to {{ $ordersCount }} {{ \Illuminate\Support\Str::plural('order', $ordersCount) }}</span>
                                </span>
                            </button>
                        @else
                            <form method="POST" action="{{ route('admin.products.destroy', $product) }}" class="h-100" data-confirm="Delete product '{{ $product->name }}'?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="quick-action-tile tile-danger">
                                    <span class="quick-action-icon bg-danger-subtle text-danger">
                                        <i class="bi bi-trash"></i>
                                    </span>
                                    <span class="min-w-0">
                                        <span class="d-block fw-semibold small text-danger">Delete Product</span>
                                        <span class="d-block text-secondary" style="font-size: 0.74rem;">Permanently remove</span>
                                    </span>
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
