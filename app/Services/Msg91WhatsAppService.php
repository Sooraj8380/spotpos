<?php

namespace App\Services;

use App\Http\Controllers\Api\V1\QrOrderingController;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Token;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class Msg91WhatsAppService
{
    public const AVAILABLE_TEMPLATE_FIELDS = [
        'token_number' => 'Token Number',
        'ordered_at' => 'Order Date & Time',
        'paid_at' => 'Paid Date & Time',
        'event_name' => 'Event Name (or Shop Name)',
        'event_or_shop_name' => 'Event Name with Place (or Shop Name)',
        'event_place' => 'Event Place',
        'shop_name' => 'Shop Name',
        'order_number' => 'Order Number',
        'customer_name' => 'Customer Name',
        'customer_mobile' => 'Customer Phone',
        'items_names' => 'Ordered Items (Names Only)',
        'items_summary' => 'Items & Quantities (e.g. 2x Coffee)',
        'items_quantities' => 'Item Quantities List (e.g. 2, 1)',
        'total_products' => 'Total Quantity Count',
        'total_amount' => 'Total Amount Paid (with Currency)',
        'total_amount_plain' => 'Total Amount Paid (Numeric)',
        'tracking_url' => 'Order Tracking URL',
    ];

    public function __construct(private readonly SettingService $settings)
    {
    }

    public function isEnabled(): bool
    {
        return filter_var($this->settings->get('msg91_enabled', false), FILTER_VALIDATE_BOOLEAN);
    }

    public function isConfigured(): bool
    {
        return $this->isEnabled()
            && $this->authKey() !== ''
            && $this->integratedNumber() !== ''
            && $this->templateName() !== '';
    }

    public function shouldSendForOrder(Order $order, bool $force = false): bool
    {
        if (! $this->isConfigured() || ! $order->isPaid()) {
            return false;
        }

        if (! $force && $order->whatsapp_sent_at !== null) {
            return false;
        }

        $sendNonEvent = filter_var($this->settings->get('msg91_send_for_non_event', true), FILTER_VALIDATE_BOOLEAN);
        if ($order->event_id === null && ! $sendNonEvent) {
            return false;
        }

        return $this->formatPhoneNumber($order->customer_mobile) !== null;
    }

    /**
     * Normalize customer mobile numbers into E.164 digits without a leading '+'.
     */
    public function formatPhoneNumber(?string $rawPhone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $rawPhone) ?? '';
        if ($digits === '') {
            return null;
        }

        // Strip trunk prefix '0' on 11-digit local entries like 09876543210.
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) === 10) {
            $countryCode = preg_replace('/\D+/', '', (string) $this->settings->get('msg91_default_country_code', '91')) ?? '91';
            $digits = ($countryCode !== '' ? $countryCode : '91') . $digits;
        }

        $length = strlen($digits);
        if ($length < 11 || $length > 15) {
            return null;
        }

        return $digits;
    }

    /**
     * Build the exact MSG91 v5 WhatsApp outbound template payload for an order.
     *
     * @return array<string, mixed>
     */
    public function buildPayload(Order $order, ?Token $token = null): array
    {
        $order->loadMissing(['items', 'token', 'event']);
        $resolvedToken = $token ?? $order->token;
        $recipient = $this->formatPhoneNumber($order->customer_mobile);

        if ($recipient === null) {
            throw new RuntimeException('Customer phone number is invalid for WhatsApp delivery.');
        }

        $components = [];
        $slotDefaults = [
            'body_1' => 'token_number',
            'body_2' => 'ordered_at',
            'body_3' => 'event_name',
            'body_4' => 'items_names',
            'body_5' => 'total_products',
            'body_6' => 'total_amount',
        ];

        foreach ($slotDefaults as $slot => $defaultField) {
            $settingKey = 'msg91_' . $slot;
            $fieldKey = (string) $this->settings->get($settingKey, $defaultField);
            $components[$slot] = [
                'type' => 'text',
                'value' => $this->sanitizeTemplateText($this->resolveTemplateFieldValue($fieldKey, $order, $resolvedToken)),
            ];
        }

        return [
            'integrated_number' => $this->integratedNumber(),
            'content_type' => 'template',
            'payload' => [
                'messaging_product' => 'whatsapp',
                'type' => 'template',
                'template' => [
                    'name' => $this->templateName(),
                    'language' => [
                        'code' => $this->templateLanguage(),
                        'policy' => 'deterministic',
                    ],
                    'namespace' => $this->templateNamespace(),
                    'to_and_components' => [
                        [
                            'to' => [$recipient],
                            'components' => $components,
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Send the order confirmation template message via MSG91 and persist delivery metadata on the order.
     */
    public function sendOrderConfirmation(
        Order $order,
        ?Token $token = null,
        bool $force = false,
        bool $throwOnFailure = false
    ): bool {
        if (! $this->shouldSendForOrder($order, $force)) {
            return false;
        }

        try {
            $payload = $this->buildPayload($order, $token);
            $timeout = max(3, (int) config('services.msg91.timeout', 10));

            $response = Http::timeout($timeout)
                ->acceptJson()
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'authkey' => $this->authKey(),
                ])
                ->post($this->endpoint(), $payload);

            $data = $response->json();
            $data = is_array($data) ? $data : [];

            $isApiFailure = ! $response->successful()
                || strtolower((string) ($data['status'] ?? '')) === 'fail'
                || (bool) ($data['hasError'] ?? false);

            if ($isApiFailure) {
                $errorMessage = $this->extractErrorMessage($data, $response->status(), $response->body());
                throw new RuntimeException($errorMessage);
            }

            $requestId = $data['request_id'] ?? ($data['data']['request_id'] ?? null);

            $order->update([
                'whatsapp_status' => Order::WHATSAPP_STATUS_SENT,
                'whatsapp_sent_at' => now(),
                'whatsapp_request_id' => is_string($requestId) && $requestId !== '' ? $requestId : null,
                'whatsapp_error' => null,
            ]);

            return true;
        } catch (Throwable $e) {
            $order->update([
                'whatsapp_status' => Order::WHATSAPP_STATUS_FAILED,
                'whatsapp_error' => mb_substr($e->getMessage(), 0, 1000),
            ]);

            Log::warning('MSG91 WhatsApp order confirmation failed', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'error' => $e->getMessage(),
            ]);

            if ($throwOnFailure) {
                throw $e;
            }

            return false;
        }
    }

    private function resolveTemplateFieldValue(string $fieldKey, Order $order, ?Token $token): string
    {
        if (str_starts_with($fieldKey, 'static:')) {
            return substr($fieldKey, 7);
        }

        $shopName = (string) $this->settings->get('shop_name', config('app.name', 'SpotPOS'));
        $currencySymbol = (string) $this->settings->get('currency_symbol', '₹');
        $eventName = $order->event?->name;
        $eventPlace = $order->event?->place;
        $tokenNumber = $token?->token_number ?: $order->token_number ?: '-';

        return match ($fieldKey) {
            'customer_name' => (string) $order->customer_name,
            'customer_mobile' => (string) ($this->formatPhoneNumber($order->customer_mobile) ?? $order->customer_mobile),
            'event_or_shop_name' => $eventName
                ? ($eventPlace ? "{$eventName} ({$eventPlace})" : $eventName)
                : $shopName,
            'event_name' => $eventName ?: $shopName,
            'event_place' => $eventPlace ?: $shopName,
            'shop_name' => $shopName,
            'order_number' => (string) $order->order_number,
            'token_number' => (string) $tokenNumber,
            'items_names' => $this->formatItemsList($order, false),
            'items_summary' => $this->formatItemsList($order, true),
            'items_quantities' => $this->formatItemsQuantities($order),
            'total_products' => (string) ((int) $order->total_products),
            'total_amount' => $currencySymbol . number_format((float) $order->total_amount, 2),
            'total_amount_plain' => number_format((float) $order->total_amount, 2, '.', ''),
            'paid_at' => ($order->paid_at ?? $order->ordered_at ?? now())->format('d M Y, h:i A'),
            'ordered_at' => ($order->ordered_at ?? $order->paid_at ?? now())->format('d M Y, h:i A'),
            'tracking_url' => route('shop.orders.show', [
                'orderNumber' => $order->order_number,
                'token' => QrOrderingController::generateTrackingToken($order),
            ]),
            default => '-',
        };
    }

    private function formatItemsList(Order $order, bool $withQuantity): string
    {
        if ($order->items->isEmpty()) {
            return $order->total_products . ' item(s)';
        }

        $parts = $order->items->map(function (OrderItem $item) use ($withQuantity): string {
            return $withQuantity
                ? $item->quantity . 'x ' . $item->product_name
                : (string) $item->product_name;
        })->values();

        if ($parts->count() <= 4) {
            return $parts->implode(', ');
        }

        $remaining = $parts->count() - 4;

        return $parts->take(4)->implode(', ') . " +{$remaining} more";
    }

    private function formatItemsQuantities(Order $order): string
    {
        if ($order->items->isEmpty()) {
            return (string) ((int) $order->total_products);
        }

        return $order->items->map(fn (OrderItem $item): string => (string) ((int) $item->quantity))->implode(', ');
    }

    /**
     * WhatsApp Cloud API rejects newlines, tabs, and 4+ consecutive spaces in single-line template variables.
     */
    private function sanitizeTemplateText(string $value): string
    {
        $cleaned = preg_replace('/[\r\n\t]+/u', ' ', $value) ?? '';
        $collapsed = trim(preg_replace('/\s{2,}/u', ' ', $cleaned) ?? '');

        return $collapsed !== '' ? mb_substr($collapsed, 0, 500) : '-';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function extractErrorMessage(array $data, int $statusCode, string $rawBody): string
    {
        $message = $data['message']
            ?? $data['errors']
            ?? ($data['error']['message'] ?? null);

        if (is_array($message)) {
            $message = json_encode($message);
        }

        $text = is_string($message) && trim($message) !== ''
            ? trim($message)
            : trim(mb_substr($rawBody, 0, 300));

        return 'MSG91 HTTP ' . $statusCode . ($text !== '' ? ': ' . $text : '');
    }

    private function authKey(): string
    {
        return trim((string) $this->settings->get('msg91_auth_key', ''));
    }

    private function integratedNumber(): string
    {
        return preg_replace('/\D+/', '', (string) $this->settings->get('msg91_integrated_number', '')) ?? '';
    }

    private function templateName(): string
    {
        return trim((string) $this->settings->get('msg91_template_name', 'event_order_confirmation'));
    }

    private function templateLanguage(): string
    {
        return trim((string) $this->settings->get('msg91_template_language', 'en')) ?: 'en';
    }

    private function templateNamespace(): ?string
    {
        $ns = trim((string) $this->settings->get('msg91_namespace', ''));

        return $ns !== '' ? $ns : null;
    }

    private function endpoint(): string
    {
        return trim((string) config('services.msg91.endpoint', 'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/'));
    }
}
