<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\V1\QrOrderingController;
use App\Models\Event;
use App\Models\Order;
use App\Models\Product;
use App\Services\SettingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ShopController extends Controller
{
    public function __construct(private readonly SettingService $settings)
    {
    }

    /**
     * Customer QR storefront (/shop & /shop?event=CODE).
     */
    public function index(Request $request): View
    {
        $context = $this->resolveShopContext($request);
        $products = $this->loadMenuProducts($context['event'], $context['eventStatus']);

        return view('shop.index', array_merge($context, [
            'products' => $products,
        ]));
    }

    /**
     * Mobile-first checkout page (/shop/checkout).
     */
    public function checkout(Request $request): View
    {
        $context = $this->resolveShopContext($request);
        $products = $this->loadMenuProducts($context['event'], $context['eventStatus']);
        $razorpayKeyId = (string) $this->settings->get('razorpay_key_id', '');
        $razorpayKeySecret = (string) $this->settings->get('razorpay_key_secret', '');

        return view('shop.checkout', array_merge($context, [
            'products' => $products,
            'razorpayKeyId' => $razorpayKeyId,
            'razorpayConfigured' => $razorpayKeyId !== '' && $razorpayKeySecret !== '',
        ]));
    }

    /**
     * Single customer order & token receipt / live status page (/shop/orders/{orderNumber}).
     */
    public function showOrder(Request $request, string $orderNumber): View
    {
        $providedToken = (string) $request->query('token', '');
        $order = Order::query()
            ->with(['items', 'token', 'event', 'latestPayment'])
            ->where('order_number', $orderNumber)
            ->first();

        if (! $order || $providedToken === '' || ! hash_equals(QrOrderingController::generateTrackingToken($order), $providedToken)) {
            abort(403, 'Invalid or missing order tracking token.');
        }

        $context = $this->resolveShopContext($request, $order->event);

        return view('shop.order-show', array_merge($context, [
            'order' => $order,
            'trackingToken' => $providedToken,
            'isNewOrder' => $request->boolean('new'),
        ]));
    }

    /**
     * Resolve shop settings and optional event context from QR code query parameter.
     */
    private function resolveShopContext(Request $request, ?Event $fallbackEvent = null): array
    {
        $eventCode = trim((string) $request->query('event', ''));
        $event = null;
        $eventStatus = 'none';

        if ($eventCode !== '') {
            $event = Event::query()->where('code', $eventCode)->first();
            if (! $event) {
                $eventStatus = 'invalid';
            } elseif (! $event->is_active) {
                $eventStatus = 'closed';
            } else {
                $eventStatus = 'active';
            }
        } elseif ($fallbackEvent) {
            $event = $fallbackEvent;
            $eventCode = $fallbackEvent->code;
            $eventStatus = $fallbackEvent->is_active ? 'active' : 'closed';
        }

        $logoPath = $this->settings->get('shop_logo');
        $bannerPath = $this->settings->get('shop_banner');

        $logoUrl = $this->resolveMediaUrl($logoPath);
        $customBannerUrl = $this->resolveMediaUrl($bannerPath);
        $bannerUrl = $customBannerUrl ?? asset('img/bannerimg.jpg');
        $bannerWebUrl = $customBannerUrl ?? asset('img/bannerimg-web.jpg');

        return [
            'shop' => [
                'name' => (string) $this->settings->get('shop_name', 'SpotPOS Cafe & Bistro'),
                'contact' => (string) $this->settings->get('shop_contact_number', ''),
                'email' => (string) $this->settings->get('shop_email', ''),
                'address' => (string) $this->settings->get('shop_address', ''),
                'currency' => (string) $this->settings->get('currency_symbol', '₹'),
                'logo_url' => $logoUrl,
                'banner_url' => $bannerUrl,
                'banner_web_url' => $bannerWebUrl,
            ],
            'event' => $event,
            'eventCode' => $eventCode,
            'eventStatus' => $eventStatus,
        ];
    }

    /**
     * Load active products with precomputed unit pricing for rendering and JS cart.
     * When an event is resolved, strictly limit to products selected for that event.
     */
    private function loadMenuProducts(?Event $event = null, string $eventStatus = 'none'): array
    {
        if ($eventStatus === 'invalid') {
            return [];
        }

        if ($event !== null) {
            $products = $event->products()
                ->where('products.is_active', true)
                ->orderBy('products.sort_order')
                ->orderBy('products.name')
                ->get();

            return $products->map(function (Product $product): array {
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
            })
                ->values()
                ->all();
        }

        return Product::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(function (Product $product): array {
                $pricing = $product->calculateUnitPricing();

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
                    'unit_pricing' => $pricing,
                ];
            })
            ->values()
            ->all();
    }

    private function resolveMediaUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        return Storage::disk('public')->url($path);
    }
}
