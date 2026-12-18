<?php

namespace App\Services;

use App\Jobs\SendOrderWhatsAppConfirmation;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentLog;
use App\Models\Token;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class RazorpayService
{
    public function __construct(
        private readonly TokenGenerationService $tokenService,
        private readonly ThermalPrinterService $printerService,
        private readonly Msg91WhatsAppService $whatsAppService
    ) {
    }

    public function keyId(): string
    {
        return trim((string) config('services.razorpay.key_id', ''));
    }

    public function keySecret(): string
    {
        return trim((string) config('services.razorpay.key_secret', ''));
    }

    public function webhookSecret(): string
    {
        return trim((string) config('services.razorpay.webhook_secret', ''));
    }

    public function gatewayMode(): string
    {
        $configured = strtolower(trim((string) config('services.razorpay.mode', '')));
        if (in_array($configured, ['test', 'live'], true)) {
            return $configured;
        }

        return str_starts_with($this->keyId(), 'rzp_live_') ? 'live' : 'test';
    }

    public function baseUrl(): string
    {
        return rtrim((string) config('services.razorpay.base_url', 'https://api.razorpay.com/v1'), '/');
    }

    public function isConfigured(): bool
    {
        return $this->keyId() !== '' && $this->keySecret() !== '';
    }

    /**
     * Create a Razorpay order via server-side API and record a pending Payment row.
     */
    public function createGatewayOrder(Order $order, ?string $idempotencyKey = null, ?string $ipAddress = null): Payment
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Razorpay API credentials are not configured in environment.');
        }

        $amountInPaise = (int) round((float) $order->total_amount * 100);
        if ($amountInPaise <= 0) {
            throw new RuntimeException('Order total must be greater than zero for online payment.');
        }

        $requestPayload = [
            'amount' => $amountInPaise,
            'currency' => 'INR',
            'receipt' => $order->order_number,
            'payment_capture' => 1,
            'notes' => [
                'order_id' => (string) $order->id,
                'order_number' => (string) $order->order_number,
                'event_id' => $order->event_id ? (string) $order->event_id : 'general',
                'source' => (string) $order->source,
                'customer_name' => (string) $order->customer_name,
                'customer_mobile' => (string) $order->customer_mobile,
            ],
        ];

        $response = Http::timeout(10)
            ->withBasicAuth($this->keyId(), $this->keySecret())
            ->post($this->baseUrl() . '/orders', $requestPayload);

        $data = $response->json() ?? [];

        if (! $response->successful() || empty($data['id'])) {
            $this->recordLog([
                'order_id' => $order->id,
                'source' => 'create_order',
                'event_type' => 'order.create_failed',
                'http_status' => $response->status(),
                'request_payload' => $requestPayload,
                'response_payload' => is_array($data) ? $data : ['raw' => $response->body()],
                'ip_address' => $ipAddress,
            ]);

            Log::warning('Razorpay order creation failed', [
                'order_id' => $order->id,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new RuntimeException('Unable to initialize payment gateway order.');
        }

        $payment = Payment::create([
            'order_id' => $order->id,
            'idempotency_key' => $idempotencyKey,
            'razorpay_order_id' => $data['id'],
            'amount' => $order->total_amount,
            'currency' => $data['currency'] ?? 'INR',
            'gateway_mode' => $this->gatewayMode(),
            'status' => Payment::STATUS_PENDING,
            'gateway_status' => $data['status'] ?? 'created',
            'razorpay_created_at' => ! empty($data['created_at']) ? Carbon::createFromTimestamp((int) $data['created_at']) : null,
        ]);

        $this->recordLog([
            'payment_id' => $payment->id,
            'order_id' => $order->id,
            'source' => 'create_order',
            'event_type' => 'order.created',
            'razorpay_order_id' => $payment->razorpay_order_id,
            'http_status' => $response->status(),
            'request_payload' => $requestPayload,
            'response_payload' => $data,
            'ip_address' => $ipAddress,
        ]);

        return $payment;
    }

    /**
     * Verify Razorpay checkout payment signature using HMAC-SHA256.
     */
    public function verifyCheckoutSignature(
        string $razorpayOrderId,
        string $razorpayPaymentId,
        string $razorpaySignature
    ): bool {
        $keySecret = $this->keySecret();
        if ($keySecret === '' || $razorpayOrderId === '' || $razorpayPaymentId === '' || $razorpaySignature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $razorpayOrderId . '|' . $razorpayPaymentId, $keySecret);

        return hash_equals($expected, $razorpaySignature);
    }

    /**
     * Verify Razorpay webhook X-Razorpay-Signature header against raw request body.
     */
    public function verifyWebhookSignature(string $rawBody, string $signature): bool
    {
        $webhookSecret = $this->webhookSecret();
        if ($webhookSecret === '' || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $webhookSecret);

        return hash_equals($expected, $signature);
    }

    /**
     * Fetch authoritative payment details from Razorpay API.
     */
    public function fetchGatewayPayment(
        string $razorpayPaymentId,
        ?Payment $payment = null,
        string $source = 'checkout_verify',
        ?string $ipAddress = null
    ): array {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Razorpay API credentials are not configured in environment.');
        }

        $response = Http::timeout(10)
            ->withBasicAuth($this->keyId(), $this->keySecret())
            ->get($this->baseUrl() . "/payments/{$razorpayPaymentId}");

        $data = $response->json() ?? [];

        $this->recordLog([
            'payment_id' => $payment?->id,
            'order_id' => $payment?->order_id,
            'source' => $source,
            'event_type' => $response->successful() ? 'payment.fetched' : 'payment.fetch_failed',
            'razorpay_order_id' => $payment?->razorpay_order_id ?? ($data['order_id'] ?? null),
            'razorpay_payment_id' => $razorpayPaymentId,
            'http_status' => $response->status(),
            'response_payload' => is_array($data) ? $data : ['raw' => $response->body()],
            'ip_address' => $ipAddress,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Unable to fetch Razorpay payment details (HTTP ' . $response->status() . ').');
        }

        return is_array($data) ? $data : [];
    }

    /**
     * Explicitly capture an authorized Razorpay payment for the exact order amount.
     */
    public function captureGatewayPayment(
        string $razorpayPaymentId,
        int $amountInPaise,
        string $currency = 'INR',
        ?Payment $payment = null,
        string $source = 'checkout_verify',
        ?string $ipAddress = null
    ): array {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Razorpay API credentials are not configured in environment.');
        }

        $requestPayload = [
            'amount' => $amountInPaise,
            'currency' => $currency,
        ];

        $response = Http::timeout(10)
            ->withBasicAuth($this->keyId(), $this->keySecret())
            ->post($this->baseUrl() . "/payments/{$razorpayPaymentId}/capture", $requestPayload);

        $data = $response->json() ?? [];

        $this->recordLog([
            'payment_id' => $payment?->id,
            'order_id' => $payment?->order_id,
            'source' => $source,
            'event_type' => $response->successful() ? 'payment.captured_api' : 'payment.capture_failed',
            'razorpay_order_id' => $payment?->razorpay_order_id ?? ($data['order_id'] ?? null),
            'razorpay_payment_id' => $razorpayPaymentId,
            'http_status' => $response->status(),
            'request_payload' => $requestPayload,
            'response_payload' => is_array($data) ? $data : ['raw' => $response->body()],
            'ip_address' => $ipAddress,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Unable to capture Razorpay payment (HTTP ' . $response->status() . ').');
        }

        return is_array($data) ? $data : [];
    }

    /**
     * Fetch all payment attempts attached to a Razorpay order (useful when checkout callback didn't return).
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchGatewayOrderPayments(
        string $razorpayOrderId,
        ?Payment $payment = null,
        string $source = 'admin_sync',
        ?string $ipAddress = null
    ): array {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Razorpay API credentials are not configured in environment.');
        }

        $response = Http::timeout(10)
            ->withBasicAuth($this->keyId(), $this->keySecret())
            ->get($this->baseUrl() . "/orders/{$razorpayOrderId}/payments");

        $data = $response->json() ?? [];

        $this->recordLog([
            'payment_id' => $payment?->id,
            'order_id' => $payment?->order_id,
            'source' => $source,
            'event_type' => $response->successful() ? 'order.payments_fetched' : 'order.payments_fetch_failed',
            'razorpay_order_id' => $razorpayOrderId,
            'http_status' => $response->status(),
            'response_payload' => is_array($data) ? $data : ['raw' => $response->body()],
            'ip_address' => $ipAddress,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Unable to fetch Razorpay order payments (HTTP ' . $response->status() . ').');
        }

        return is_array($data['items'] ?? null) ? $data['items'] : [];
    }

    /**
     * Process a verified, captured payment atomically & idempotently.
     * Generates a single unique token ONLY after payment verification succeeds and dispatches it to the stall handler.
     */
    public function processVerifiedPayment(
        string $razorpayOrderId,
        string $razorpayPaymentId,
        ?string $razorpaySignature = null,
        array $gatewayDetails = [],
        ?array $webhookPayload = null,
        string $logSource = 'checkout_verify',
        ?string $ipAddress = null
    ): Payment {
        if (empty($gatewayDetails)) {
            throw new RuntimeException('Authoritative gateway payment details are required to confirm payment.');
        }

        $result = DB::transaction(function () use (
            $razorpayOrderId,
            $razorpayPaymentId,
            $razorpaySignature,
            $gatewayDetails,
            $webhookPayload,
            $logSource,
            $ipAddress
        ): array {
            $payment = Payment::query()
                ->where('razorpay_order_id', $razorpayOrderId)
                ->lockForUpdate()
                ->firstOrFail();

            // Idempotency guard: never re-process an already verified/successful payment.
            if ($payment->status === Payment::STATUS_SUCCESS) {
                $existingOrder = Order::query()->with('token')->findOrFail($payment->order_id);
                $token = $existingOrder->token ?? $this->tokenService->generateForOrder($existingOrder);

                if ($payment->token_id !== $token->id || $payment->token_number !== $token->token_number) {
                    $payment->update([
                        'token_id' => $token->id,
                        'token_number' => $token->token_number,
                    ]);
                }

                return [
                    'payment' => $payment->fresh(),
                    'order' => $existingOrder,
                    'token' => $token,
                    'newly_verified' => false,
                ];
            }

            // Ensure razorpay_payment_id is not already claimed by a different payment row.
            $duplicatePayment = Payment::query()
                ->where('razorpay_payment_id', $razorpayPaymentId)
                ->where('id', '!=', $payment->id)
                ->exists();
            if ($duplicatePayment) {
                throw new RuntimeException('Duplicate Razorpay payment ID detected.');
            }

            $order = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();

            if (($gatewayDetails['status'] ?? null) !== 'captured') {
                throw new RuntimeException('Gateway payment is not in captured state.');
            }

            if (isset($gatewayDetails['order_id']) && $gatewayDetails['order_id'] !== $razorpayOrderId) {
                throw new RuntimeException('Gateway payment order ID mismatch.');
            }

            if (isset($gatewayDetails['id']) && $gatewayDetails['id'] !== $razorpayPaymentId) {
                throw new RuntimeException('Gateway payment ID mismatch.');
            }

            $currency = strtoupper((string) ($gatewayDetails['currency'] ?? ''));
            if ($currency !== 'INR') {
                throw new RuntimeException('Payment currency mismatch.');
            }

            $expectedPaise = (int) round((float) $order->total_amount * 100);
            if (! isset($gatewayDetails['amount']) || (int) $gatewayDetails['amount'] !== $expectedPaise) {
                throw new RuntimeException('Payment amount mismatch with order total.');
            }

            $extracted = $this->extractGatewayAttributes($gatewayDetails);
            $now = now();

            $order->update([
                'payment_status' => Payment::STATUS_SUCCESS,
                'order_status' => Order::STATUS_ORDER_RECEIVED,
                'paid_at' => $now,
            ]);

            $token = $this->tokenService->generateForOrder($order);

            $payment->update(array_merge($extracted, [
                'token_id' => $token->id,
                'token_number' => $token->token_number,
                'razorpay_payment_id' => $razorpayPaymentId,
                'razorpay_signature' => $razorpaySignature ?? $payment->razorpay_signature,
                'status' => Payment::STATUS_SUCCESS,
                'gateway_status' => 'captured',
                'captured' => true,
                'captured_at' => $extracted['captured_at'] ?? $now,
                'verified_at' => $now,
                'payment_date' => $now,
                'verification_payload' => $gatewayDetails,
                'webhook_payload' => $webhookPayload ?? $payment->webhook_payload,
                'failure_reason' => null,
                'error_code' => null,
                'error_source' => null,
                'error_step' => null,
                'error_reason' => null,
            ]));

            $this->recordLog([
                'payment_id' => $payment->id,
                'order_id' => $order->id,
                'source' => $logSource,
                'event_type' => 'payment.verified',
                'razorpay_order_id' => $razorpayOrderId,
                'razorpay_payment_id' => $razorpayPaymentId,
                'http_status' => 200,
                'response_payload' => [
                    'token_id' => $token->id,
                    'token_number' => $token->token_number,
                    'payment_method' => $extracted['payment_method'] ?? null,
                    'acquirer_rrn' => $extracted['acquirer_rrn'] ?? null,
                ],
                'ip_address' => $ipAddress,
            ]);

            return [
                'payment' => $payment->fresh(),
                'order' => $order->fresh(['items', 'token', 'event']),
                'token' => $token,
                'newly_verified' => true,
            ];
        });

        if ($result['newly_verified']) {
            $this->dispatchPostPaymentSideEffects(
                $result['order'],
                $result['token']
            );
        }

        return $result['payment'];
    }

    public function markPaymentFailed(
        string $razorpayOrderId,
        ?string $razorpayPaymentId,
        string $reason,
        ?array $webhookPayload = null,
        ?array $paymentEntity = null,
        string $logSource = 'checkout_verify',
        ?string $ipAddress = null
    ): ?Payment {
        return DB::transaction(function () use (
            $razorpayOrderId,
            $razorpayPaymentId,
            $reason,
            $webhookPayload,
            $paymentEntity,
            $logSource,
            $ipAddress
        ): ?Payment {
            $payment = Payment::query()
                ->where('razorpay_order_id', $razorpayOrderId)
                ->lockForUpdate()
                ->first();

            if (! $payment || $payment->status === Payment::STATUS_SUCCESS) {
                return $payment;
            }

            $extracted = $paymentEntity ? $this->extractGatewayAttributes($paymentEntity) : [];

            $payment->update(array_merge($extracted, [
                'razorpay_payment_id' => $razorpayPaymentId ?? $payment->razorpay_payment_id,
                'status' => Payment::STATUS_FAILED,
                'gateway_status' => $paymentEntity['status'] ?? 'failed',
                'captured' => false,
                'failure_reason' => mb_substr($reason, 0, 255),
                'error_code' => $paymentEntity['error_code'] ?? $payment->error_code,
                'error_source' => $paymentEntity['error_source'] ?? $payment->error_source,
                'error_step' => $paymentEntity['error_step'] ?? $payment->error_step,
                'error_reason' => $paymentEntity['error_reason'] ?? $payment->error_reason,
                'payment_date' => now(),
                'verification_payload' => $paymentEntity ?? $payment->verification_payload,
                'webhook_payload' => $webhookPayload ?? $payment->webhook_payload,
            ]));

            $payment->order()->update([
                'payment_status' => Payment::STATUS_FAILED,
            ]);

            $this->recordLog([
                'payment_id' => $payment->id,
                'order_id' => $payment->order_id,
                'source' => $logSource,
                'event_type' => 'payment.failed',
                'razorpay_order_id' => $razorpayOrderId,
                'razorpay_payment_id' => $razorpayPaymentId,
                'http_status' => 422,
                'response_payload' => $paymentEntity ?? ['reason' => $reason],
                'ip_address' => $ipAddress,
            ]);

            return $payment->fresh();
        });
    }

    /**
     * Initiate a real refund on Razorpay API (when razorpay_payment_id exists) and record locally.
     */
    public function initiateGatewayRefund(
        Payment $payment,
        float $refundAmount,
        ?string $manualRefundId = null,
        ?string $ipAddress = null
    ): Payment {
        $refundId = $manualRefundId;
        $gatewayResponse = null;

        if ($payment->razorpay_payment_id && $this->isConfigured()) {
            $amountInPaise = (int) round($refundAmount * 100);
            $requestPayload = [
                'amount' => $amountInPaise,
                'speed' => 'normal',
                'notes' => [
                    'order_id' => (string) $payment->order_id,
                    'payment_id' => (string) $payment->id,
                ],
            ];

            $response = Http::timeout(10)
                ->withBasicAuth($this->keyId(), $this->keySecret())
                ->post($this->baseUrl() . "/payments/{$payment->razorpay_payment_id}/refund", $requestPayload);

            $data = $response->json() ?? [];

            $this->recordLog([
                'payment_id' => $payment->id,
                'order_id' => $payment->order_id,
                'source' => 'refund_api',
                'event_type' => $response->successful() ? 'refund.initiated' : 'refund.failed',
                'razorpay_order_id' => $payment->razorpay_order_id,
                'razorpay_payment_id' => $payment->razorpay_payment_id,
                'http_status' => $response->status(),
                'request_payload' => $requestPayload,
                'response_payload' => is_array($data) ? $data : ['raw' => $response->body()],
                'ip_address' => $ipAddress,
            ]);

            if (! $response->successful() || empty($data['id'])) {
                $err = $data['error']['description'] ?? ('Razorpay refund API error (HTTP ' . $response->status() . ').');
                throw new RuntimeException($err);
            }

            $refundId = $data['id'];
            $gatewayResponse = $data;
        }

        return $this->recordRefund(
            $payment,
            $refundAmount,
            $refundId ?? ('rfnd_manual_' . $payment->id),
            $gatewayResponse
        );
    }

    public function recordRefund(
        Payment $payment,
        float $refundAmount,
        ?string $refundId = null,
        ?array $webhookPayload = null
    ): Payment {
        return DB::transaction(function () use ($payment, $refundAmount, $refundId, $webhookPayload): Payment {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === Payment::STATUS_REFUNDED) {
                if ($refundId !== null && $locked->refund_id === $refundId) {
                    return $locked->fresh();
                }

                throw new RuntimeException('Payment has already been refunded.');
            }

            if ($locked->status !== Payment::STATUS_SUCCESS) {
                throw new RuntimeException('Only successful payments can be refunded.');
            }

            if ($refundAmount <= 0 || $refundAmount > (float) $locked->amount) {
                throw new RuntimeException('Invalid refund amount.');
            }

            $order = Order::query()->whereKey($locked->order_id)->lockForUpdate()->firstOrFail();

            $locked->update([
                'status' => Payment::STATUS_REFUNDED,
                'gateway_status' => 'refunded',
                'refunded_amount' => round(min((float) $locked->amount, $refundAmount), 2),
                'refund_id' => $refundId ?? $locked->refund_id,
                'refunded_at' => now(),
                'webhook_payload' => $webhookPayload ?? $locked->webhook_payload,
            ]);

            $order->update([
                'payment_status' => Payment::STATUS_REFUNDED,
                'order_status' => Order::STATUS_REFUNDED,
            ]);

            if ($order->token) {
                $order->token->update(['status' => Token::STATUS_CANCELLED]);
            }

            return $locked->fresh();
        });
    }

    public function recordLog(array $attributes): ?PaymentLog
    {
        try {
            return PaymentLog::create(array_merge([
                'created_at' => now(),
            ], $attributes));
        } catch (Throwable $e) {
            Log::warning('Failed to persist payment audit log', [
                'error' => $e->getMessage(),
                'event_type' => $attributes['event_type'] ?? null,
            ]);

            return null;
        }
    }

    /**
     * Extract structured instrument, acquirer, fee, payer, and timestamp fields from Razorpay Payment entity.
     *
     * @param  array<string, mixed>  $entity
     * @return array<string, mixed>
     */
    private function extractGatewayAttributes(array $entity): array
    {
        $acquirer = is_array($entity['acquirer_data'] ?? null) ? $entity['acquirer_data'] : [];
        $card = is_array($entity['card'] ?? null) ? $entity['card'] : [];

        return array_filter([
            'payment_method' => isset($entity['method']) ? (string) $entity['method'] : null,
            'vpa' => isset($entity['vpa']) && $entity['vpa'] !== '' ? (string) $entity['vpa'] : null,
            'bank' => isset($entity['bank']) && $entity['bank'] !== '' ? (string) $entity['bank'] : null,
            'wallet' => isset($entity['wallet']) && $entity['wallet'] !== '' ? (string) $entity['wallet'] : null,
            'card_network' => isset($card['network']) ? (string) $card['network'] : null,
            'card_last4' => isset($card['last4']) ? (string) $card['last4'] : null,
            'card_type' => isset($card['type']) ? (string) $card['type'] : null,
            'acquirer_rrn' => isset($acquirer['rrn']) && $acquirer['rrn'] !== '' ? (string) $acquirer['rrn'] : null,
            'acquirer_upi_txn_id' => isset($acquirer['upi_transaction_id']) && $acquirer['upi_transaction_id'] !== ''
                ? (string) $acquirer['upi_transaction_id']
                : (isset($acquirer['bank_transaction_id']) && $acquirer['bank_transaction_id'] !== '' ? (string) $acquirer['bank_transaction_id'] : null),
            'acquirer_auth_code' => isset($acquirer['auth_code']) && $acquirer['auth_code'] !== '' ? (string) $acquirer['auth_code'] : null,
            'payer_email' => isset($entity['email']) && $entity['email'] !== '' ? (string) $entity['email'] : null,
            'payer_contact' => isset($entity['contact']) && $entity['contact'] !== '' ? (string) $entity['contact'] : null,
            'fee_amount' => isset($entity['fee']) ? round(((float) $entity['fee']) / 100, 2) : null,
            'tax_amount' => isset($entity['tax']) ? round(((float) $entity['tax']) / 100, 2) : null,
            'razorpay_created_at' => ! empty($entity['created_at']) ? Carbon::createFromTimestamp((int) $entity['created_at']) : null,
        ], static fn ($v) => $v !== null);
    }

    private function dispatchPostPaymentSideEffects(Order $order, Token $token): void
    {
        if ($this->printerService->shouldAutoPrint($order)) {
            // ThermalPrinterService handles exceptions internally and routes to the event's stall printer/queue.
            $this->printerService->printTokenReceipt($order, $token, false);
        }

        if ($this->whatsAppService->shouldSendForOrder($order)) {
            try {
                $order->update([
                    'whatsapp_status' => Order::WHATSAPP_STATUS_PENDING,
                    'whatsapp_error' => null,
                ]);

                SendOrderWhatsAppConfirmation::dispatch($order->id)->afterCommit();
            } catch (Throwable $e) {
                Log::warning('Failed to dispatch WhatsApp order confirmation', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
