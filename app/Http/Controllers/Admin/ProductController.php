<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductRequest;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $stockStatus = $request->query('stock_status', '');

        $products = Product::query()
            ->withCount('orderItems')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when(in_array($stockStatus, [Product::STOCK_IN_STOCK, Product::STOCK_OUT_OF_STOCK], true), function ($query) use ($stockStatus): void {
                $query->where('stock_status', $stockStatus);
            })
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->paginate(12)
            ->withQueryString();

        return view('admin.products.index', [
            'products' => $products,
            'search' => $search,
            'stockStatus' => $stockStatus,
        ]);
    }

    public function create(): View
    {
        return view('admin.products.create', [
            'product' => new Product(['stock_status' => Product::STOCK_IN_STOCK, 'is_active' => true, 'gst_percentage' => 5, 'discount_percentage' => 0]),
        ]);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        unset($validated['image'], $validated['remove_image']);
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);

        if ($request->hasFile('image')) {
            $validated['image'] = $request->file('image')->store('products', 'public');
        }

        $validated['slug'] = $this->uniqueSlug($validated['name']);
        $validated['is_active'] = true;

        Product::create($validated);

        return redirect()->route('admin.products.index')
            ->with('success', 'Product created successfully.');
    }

    public function show(Product $product): View
    {
        $orderStats = $product->orderItems()
            ->selectRaw('COUNT(DISTINCT order_id) as orders_count, COALESCE(SUM(quantity), 0) as units_sold, COALESCE(SUM(line_total), 0) as total_revenue')
            ->first();

        return view('admin.products.show', [
            'product' => $product,
            'ordersCount' => (int) ($orderStats->orders_count ?? 0),
            'unitsSold' => (int) ($orderStats->units_sold ?? 0),
            'totalRevenue' => (float) ($orderStats->total_revenue ?? 0),
        ]);
    }

    public function edit(Product $product): View
    {
        return view('admin.products.edit', compact('product'));
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $validated = $request->validated();
        unset($validated['image'], $validated['remove_image']);
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);

        if ($request->hasFile('image')) {
            if ($product->image && ! Str::startsWith($product->image, ['http://', 'https://'])) {
                Storage::disk('public')->delete($product->image);
            }
            $validated['image'] = $request->file('image')->store('products', 'public');
        } elseif ($request->boolean('remove_image') && $product->image) {
            if (! Str::startsWith($product->image, ['http://', 'https://'])) {
                Storage::disk('public')->delete($product->image);
            }
            $validated['image'] = null;
        }

        $validated['is_active'] = true;
        $product->update($validated);

        return redirect()->route('admin.products.index')
            ->with('success', "Product '{$product->name}' updated successfully.");
    }

    public function destroy(Product $product): RedirectResponse
    {
        if ($product->hasOrders()) {
            $orderCount = $product->orderItems()->distinct('order_id')->count('order_id');

            return back()->with(
                'error',
                "Cannot delete '{$product->name}' because it is linked to {$orderCount} existing order(s) / bill(s)."
            );
        }

        if ($product->image && ! Str::startsWith($product->image, ['http://', 'https://'])) {
            Storage::disk('public')->delete($product->image);
        }

        $name = $product->name;
        $product->delete();

        return redirect()->route('admin.products.index')
            ->with('success', "Product '{$name}' deleted successfully.");
    }

    public function toggleStockStatus(Product $product): RedirectResponse
    {
        $nextStatus = $product->stock_status === Product::STOCK_IN_STOCK
            ? Product::STOCK_OUT_OF_STOCK
            : Product::STOCK_IN_STOCK;

        $product->update(['stock_status' => $nextStatus]);

        $label = Product::STOCK_STATUSES[$nextStatus];

        return back()->with('success', "'{$product->name}' marked as {$label}.");
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $i = 1;
        while (Product::query()->where('slug', $slug)->exists()) {
            $slug = $base . '-' . $i++;
        }

        return $slug;
    }
}
