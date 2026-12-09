@extends('admin.layouts.app')

@section('title', 'Products')
@section('page-title', 'Product Management')
@section('page-subtitle', 'Manage menu items, pricing, GST, discounts, and stock availability')

@section('content')
<div class="saas-card">
    <div class="saas-card-header flex-wrap gap-3">
        <div class="d-flex justify-content-between align-items-center w-100">
            <h3 class="h6 fw-bold mb-0">Products List</h3>
            <a href="{{ route('admin.products.create') }}" class="btn btn-sm btn-primary">
                <i class="bi bi-plus-lg me-1"></i> Add Product
            </a>
        </div>
        <form method="GET" action="{{ route('admin.products.index') }}" class="row g-2 align-items-center w-100">
            <div class="col-md-5">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-secondary"></i></span>
                    <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="Search product name or description...">
                </div>
            </div>
            <div class="col-6 col-md-4">
                <select name="stock_status" class="form-select form-select-sm">
                    <option value="">All Stock Status</option>
                    <option value="in_stock" {{ $stockStatus === 'in_stock' ? 'selected' : '' }}>In Stock</option>
                    <option value="out_of_stock" {{ $stockStatus === 'out_of_stock' ? 'selected' : '' }}>Out of Stock</option>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="{{ route('admin.products.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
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
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($products as $product)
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
                                <div class="text-secondary text-truncate" style="max-width: 280px; font-size: 0.74rem;">
                                    {{ $product->description }}
                                </div>
                            @endif
                        </td>
                        <td class="fw-semibold">{{ $currencySymbol }}{{ number_format((float) $product->price, 2) }}</td>
                        <td>{{ number_format((float) $product->gst_percentage, 2) }}%</td>
                        <td>{{ number_format((float) $product->discount_percentage, 2) }}%</td>
                        <td>
                            <form method="POST" action="{{ route('admin.products.toggle-stock', $product) }}" class="d-inline">
                                @csrf
                                @method('PATCH')
                                @if ($product->isInStock())
                                    <button type="submit" class="badge-soft badge-soft-success border-0" title="Click to mark Out of Stock">
                                        <i class="bi bi-check-circle-fill"></i> In Stock
                                    </button>
                                @else
                                    <button type="submit" class="badge-soft badge-soft-danger border-0" title="Click to mark In Stock">
                                        <i class="bi bi-x-circle-fill"></i> Out of Stock
                                    </button>
                                @endif
                            </form>
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <a href="{{ route('admin.products.show', $product) }}" class="btn btn-sm btn-icon btn-outline-secondary" title="View">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <a href="{{ route('admin.products.edit', $product) }}" class="btn btn-sm btn-icon btn-outline-primary" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                @if ($product->order_items_count > 0)
                                    <span class="d-inline-block" title="Cannot delete: linked to existing orders/bills">
                                        <button type="button" class="btn btn-sm btn-icon btn-outline-danger" disabled aria-label="Cannot delete product with existing orders">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </span>
                                @else
                                    <form method="POST" action="{{ route('admin.products.destroy', $product) }}" data-confirm="Delete product '{{ $product->name }}'?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-icon btn-outline-danger" title="Delete">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center py-5 text-secondary">
                            <i class="bi bi-box-seam fs-2 d-block mb-2 opacity-50"></i>
                            No products found matching your criteria.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($products->hasPages())
        <div class="saas-card-body border-top py-3">
            {{ $products->links() }}
        </div>
    @endif
</div>
@endsection
