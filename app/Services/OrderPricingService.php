<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderPricingService
{
    public const MAX_ITEM_QUANTITY = 50;

    /**
     * Validate product availability (in_stock & active; event-scoped when event is provided) and compute authoritative totals.
     *
     * @param  array<int, array{product_id: int, quantity: int}>  $requestedItems
     */
    public function calculateCart(array $requestedItems, ?Event $event = null): array
    {
        if (empty($requestedItems)) {
            throw ValidationException::withMessages([
                'items' => 'At least one product is required to create an order.',
            ]);
        }

        $productIds = collect($requestedItems)->pluck('product_id')->unique()->values();
        $products = Product::query()
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        $eventProducts = $event
            ? $event->products()->whereIn('products.id', $productIds)->get()->keyBy('id')
            : null;

        $subtotal = 0.0;
        $totalDiscount = 0.0;
        $totalGst = 0.0;
        $totalProducts = 0;
        $calculatedItems = [];
        $seenProductIds = [];

        foreach ($requestedItems as $row) {
            $productId = (int) ($row['product_id'] ?? 0);
            $qty = (int) ($row['quantity'] ?? 0);

            if ($qty < 1 || $qty > self::MAX_ITEM_QUANTITY) {
                throw ValidationException::withMessages([
                    'items' => 'Quantity per product must be between 1 and ' . self::MAX_ITEM_QUANTITY . '.',
                ]);
            }

            if (isset($seenProductIds[$productId])) {
                throw ValidationException::withMessages([
                    'items' => 'Duplicate products are not allowed in the cart.',
                ]);
            }

            $seenProductIds[$productId] = true;
            $product = $products->get($productId);

            if (! $product) {
                throw ValidationException::withMessages([
                    'items' => "Product #{$productId} does not exist.",
                ]);
            }

            if (! $product->is_active) {
                throw ValidationException::withMessages([
                    'items' => "Product '{$product->name}' is currently inactive.",
                ]);
            }

            if ($event !== null) {
                $eventProduct = $eventProducts?->get($productId);
                if (! $eventProduct) {
                    throw ValidationException::withMessages([
                        'items' => "Product '{$product->name}' is not available for this event.",
                    ]);
                }

                $eventStockStatus = (string) ($eventProduct->pivot->stock_status ?? '');
                if ($eventStockStatus !== Product::STOCK_IN_STOCK) {
                    throw ValidationException::withMessages([
                        'items' => "Product '{$product->name}' is currently Out of Stock for this event and cannot be purchased.",
                    ]);
                }
            } elseif (! $product->isInStock()) {
                throw ValidationException::withMessages([
                    'items' => "Product '{$product->name}' is currently Out of Stock and cannot be ordered.",
                ]);
            }

            $lineBase = round((float) $product->price * $qty, 2);
            $lineDiscount = round($lineBase * ((float) $product->discount_percentage / 100), 2);
            $taxable = round(max(0.0, $lineBase - $lineDiscount), 2);
            $lineGst = round($taxable * ((float) $product->gst_percentage / 100), 2);
            $lineTotal = round($taxable + $lineGst, 2);

            $subtotal = round($subtotal + $lineBase, 2);
            $totalDiscount = round($totalDiscount + $lineDiscount, 2);
            $totalGst = round($totalGst + $lineGst, 2);
            $totalProducts += $qty;

            $calculatedItems[] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'unit_price' => (float) $product->price,
                'gst_percentage' => (float) $product->gst_percentage,
                'discount_percentage' => (float) $product->discount_percentage,
                'quantity' => $qty,
                'discount_amount' => $lineDiscount,
                'gst_amount' => $lineGst,
                'line_total' => $lineTotal,
            ];
        }

        $grandTotal = round(max(0.0, $subtotal - $totalDiscount + $totalGst), 2);

        return [
            'items' => $calculatedItems,
            'total_products' => $totalProducts,
            'subtotal' => $subtotal,
            'discount_amount' => $totalDiscount,
            'gst_amount' => $totalGst,
            'total_amount' => $grandTotal,
        ];
    }

    /**
     * Persist a new order with order items inside a database transaction.
     * Retries safely if concurrent transactions collide on the daily order_number sequence.
     */
    public function createOrder(
        array $customerData,
        array $requestedItems,
        ?string $notes = null,
        string $source = 'qr_menu',
        ?int $eventId = null,
        ?Event $event = null
    ): Order {
        if ($event === null && $eventId !== null) {
            $event = Event::query()->find($eventId);
        }

        $summary = $this->calculateCart($requestedItems, $event);
        $attempts = 0;

        while (true) {
            $attempts++;

            try {
                return DB::transaction(function () use ($customerData, $summary, $notes, $source, $eventId): Order {
                    $order = Order::create([
                        'event_id' => $eventId,
                        'order_number' => $this->generateOrderNumber(),
                        'customer_name' => $customerData['customer_name'],
                        'customer_mobile' => $customerData['customer_mobile'],
                        'total_products' => $summary['total_products'],
                        'subtotal' => $summary['subtotal'],
                        'gst_amount' => $summary['gst_amount'],
                        'discount_amount' => $summary['discount_amount'],
                        'total_amount' => $summary['total_amount'],
                        'payment_status' => 'pending',
                        'order_status' => Order::STATUS_PAYMENT_PENDING,
                        'notes' => $notes,
                        'source' => $source,
                        'ordered_at' => now(),
                    ]);

                    foreach ($summary['items'] as $item) {
                        OrderItem::create(array_merge($item, ['order_id' => $order->id]));
                    }

                    return $order->load('items');
                });
            } catch (QueryException $e) {
                $isDuplicate = in_array((string) $e->getCode(), ['23000', '23505'], true)
                    || str_contains(strtolower($e->getMessage()), 'order_number');

                if (! $isDuplicate || $attempts >= 5) {
                    throw $e;
                }
            }
        }
    }

    private function generateOrderNumber(): string
    {
        $prefix = 'ORD-' . now()->format('Ymd') . '-';
        $latestOrderNumber = Order::query()
            ->where('order_number', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->value('order_number');

        if (is_string($latestOrderNumber) && preg_match('/-(\d+)$/', $latestOrderNumber, $matches)) {
            $next = ((int) $matches[1]) + 1;
        } else {
            $next = Order::query()->whereDate('created_at', today())->count() + 1;
        }

        do {
            $candidate = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            if (! Order::query()->where('order_number', $candidate)->exists()) {
                return $candidate;
            }
            $next++;
        } while ($next < 99999);

        return $prefix . strtoupper(Str::random(6));
    }
}
