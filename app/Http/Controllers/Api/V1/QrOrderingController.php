<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Services\OrderPricingService;
use App\Services\RazorpayService;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class QrOrderingController extends Controller
{
    public function __construct(
        private readonly OrderPricingService $pricingService,
        private readonly RazorpayService $razorpayService,
        private readonly SettingService $settings
    ) {
    }

    public function menu(Request $request): JsonResponse
    {
        $eventCode = trim((string) $request->query('event', ''));
        $event = $eventCode !== ''
            ? Event::query()->where('code', $eventCode)->where('is_active', true)->first()
            : null;

        if ($eventCode !== '' && ! $event) {
            return response()->json([
                'data' => [],
                'event' => null,
            ]);
        }

        if ($event) {
            $products = $event->products()
                ->where('products.is_active', true)
                ->orderBy('products.sort_order')
                ->orderBy('products.name')
                ->get()
                ->map(function (Product $product): array {
                    $stockStatus = (string) ($product->pivot->stock_status ?? Product::STOCK_IN_STOCK);

                    return [
                        'id' => $product->id,
                        'name' => $product->name,
                        'slug' => $product->slug,
                        'image_url' => $product->image_url,
                        'description' => $product->description,
                        'price' => (float) $product->price,
                        'gst_percentage' => (float) $product->gst_percentage,
                        'discount_percentage' => (float) $product->discount_percentage,
                        'stock_status' => $stockStatus,
                        'available_for_ordering' => $product->isAvailableForEvent($stockStatus),
                        'unit_pricing' => $product->calculateUnitPricing(),
                    ];
                });
        } else {
            $products = Product::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get()
                ->map(function (Product $product): array {
                    return [
                        'id' => $product->id,
                        'name' => $product->name,
                        'slug' => $product->slug,
                        'image_url' => $product->image_url,
                        'description' => $product->description,
                        'price' => (float) $product->price,
                        'gst_percentage' => (float) $product->gst_percentage,
                        'discount_percentage' => (float) $product->discount_percentage,
                        'stock_status' => $product->stock_status,
                        'available_for_ordering' => $product->isAvailableForOrdering(),
                        'unit_pricing' => $product->calculateUnitPricing(),
                    ];
                });
        }

        return response()->json([
            'data' => $products,
            'event' => $event ? [
                'id' => $event->id,
                'code' => $event->code,
                'name' => $event->name,
                'place' => $event->place,
            ] : null,
        ]);
    }

    public function createOrder(Request $request): JsonResponse
    {
        if (! $this->razorpayService->isConfigured()) {
            return response()->json([
                'message' => 'Online payment gateway is not configured. Orders require Razorpay payment.',
            ], 503);
        }

        $validated = $request->validate([
            'event_code' => ['nullable', 'string', 'max:32'],
            'customer_name' => ['required', 'string', 'min:2', 'max:50'],
            'customer_mobile' => ['required', 'string', 'regex:/^[0-9]{10,12}$/'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:' . OrderPricingService::MAX_ITEM_QUANTITY],
        ], [
            'customer_name.max' => 'Name must not exceed 50 characters.',
            'customer_mobile.regex' => 'Phone number must be 10 to 12 digits only.',
            'items.*.product_id.distinct' => 'Duplicate products are not allowed in the cart.',
            'items.*.quantity.max' => 'Quantity per product must not exceed ' . OrderPricingService::MAX_ITEM_QUANTITY . '.',
        ]);

        $event = null;
        $eventCode = trim((string) ($validated['event_code'] ?? $request->query('event', '')));
        if ($eventCode !== '') {
            $event = Event::query()->where('code', $eventCode)->where('is_active', true)->first();
            if (! $event) {
                return response()->json(['message' => 'Invalid or inactive event QR code.'], 422);
            }
        }

        $customerName = $this->sanitizePlainText($validated['customer_name']);
        $customerMobile = preg_replace('/\s+/', '', trim($validated['customer_mobile'])) ?? '';
        $notes = isset($validated['notes']) ? $this->sanitizePlainText($validated['notes']) : null;
        $idempotencyKey = isset($validated['idempotency_key']) ? trim((string) $validated['idempotency_key']) : null;
        $idempotencyKey = $idempotencyKey !== '' ? $idempotencyKey : null;

        if ($idempotencyKey !== null) {
            $existingPayment = Payment::query()
                ->with('order.items')
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if (
                $existingPayment
                && $existingPayment->order
                && $existingPayment->status === Payment::STATUS_PENDING
                && $existingPayment->razorpay_order_id
                && $existingPayment->order->customer_mobile === $customerMobile
            ) {
                return response()->json([
                    'message' => 'Order initialized. Complete Razorpay payment to generate your token.',
                    'data' => $this->buildOrderSessionPayload($existingPayment->order, $existingPayment),
                ], 200);
            }
        }

        $order = $this->pricingService->createOrder(
            [
                'customer_name' => $customerName,
                'customer_mobile' => $customerMobile,
            ],
            $validated['items'],
            $notes !== '' ? $notes : null,
            $event ? 'event_qr' : 'qr_menu',
            $event?->id,
            $event
        );

        try {
            $payment = $this->razorpayService->createGatewayOrder($order, $idempotencyKey, $request->ip());
        } catch (Throwable $e) {
            Log::warning('Razorpay order initialization failed during QR order creation', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'error' => $e->getMessage(),
            ]);

            // Remove unpaid order if Razorpay order initialization fails so no unpaid orders accumulate.
            $order->delete();

            return response()->json([
                'message' => 'Payment gateway is temporarily unavailable. Please try again.',
            ], 503);
        }

        return response()->json([
            'message' => 'Order created. Complete Razorpay payment to receive your token.',
            'data' => $this->buildOrderSessionPayload($order, $payment),
        ], 201);
    }

    public function orderStatus(Request $request, string $orderNumber): JsonResponse
    {
        $providedToken = (string) ($request->query('token') ?? $request->header('X-Order-Token', ''));
        if ($providedToken === '') {
            return response()->json(['message' => 'Order tracking token is required.'], 403);
        }

        $order = Order::query()
            ->with([
                'items',
                'token',
                'event:id,code,name,place,address,phone_number',
                'latestPayment',
            ])
            ->where('order_number', $orderNumber)
            ->first();

        if (! $order || ! hash_equals(self::generateTrackingToken($order), $providedToken)) {
            return response()->json(['message' => 'Invalid or unauthorized order tracking request.'], 403);
        }

        return response()->json(['data' => $order]);
    }

    public static function generateTrackingToken(Order $order): string
    {
        $secret = (string) config('app.key');

        return hash_hmac('sha256', $order->order_number . '|' . $order->customer_mobile, $secret);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildOrderSessionPayload(Order $order, Payment $payment): array
    {
        return [
            'order' => $order,
            'tracking_token' => self::generateTrackingToken($order),
            'payment' => $payment,
            'razorpay' => [
                'key_id' => $this->razorpayService->keyId(),
                'mode' => $this->razorpayService->gatewayMode(),
                'amount' => (int) round((float) $order->total_amount * 100),
                'currency' => $payment->currency ?? 'INR',
                'order_id' => $payment->razorpay_order_id,
                'shop_name' => (string) $this->settings->get('shop_name', config('app.name')),
            ],
        ];
    }

    private function sanitizePlainText(string $value): string
    {
        $cleaned = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value) ?? '';

        return trim(preg_replace('/\s+/', ' ', $cleaned) ?? '');
    }
}
