<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class RazorpayService
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly TokenGenerationService $tokenService,
        private readonly ThermalPrinterService $printerService
    ) {
    }

    /**
     * Create a Razorpay order via server-side API and record a pending Payment row.
     */
    public function createGatewayOrder(Order $order): Payment
    {
        $keyId = (string) $this->settings->get('razorpay_key_id', '');
        $keySecret = (string) $this->settings->get('razorpay_key_secret', '');

        if ($keyId === '' || $keySecret === '') {
            throw new RuntimeException('Razorpay API credentials are not configured.');
        }

        $amountInPaise = (int) round((float) $order->total_amount * 100);
        $baseUrl = rtrim((string) config('services.razorpay.base_url', 'https://api.razorpay.com/v1'), '/');

        $response = Http::timeout(10)
            ->withBasicAuth($keyId, $keySecret)
            ->post("{$baseUrl}/orders", [
                'amount' => $amountInPaise,
                'currency' => 'INR',
                'receipt' => $order->order_number,
                'notes' => [
                    'order_id' => (string) $order->id,
                    'customer_name' => $order->customer_name,
                    'customer_mobile' => $order->customer_mobile,
                ],
            ]);

        if (! $response->successful()) {
            Log::warning('Razorpay order creation failed', [
                'order_id' => $order->id,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            throw new RuntimeException('Unable to initialize payment gateway order.');
        }

        $data = $response->json();

        return Payment::create([
            'order_id' => $order->id,
            'razorpay_order_id' => $data['id'],
            'amount' => $order->total_amount,
            'currency' => $data['currency'] ?? 'INR',
            'status' => Payment::STATUS_PENDING,
        ]);
    }

    /**
     * Verify Razorpay checkout payment signature using HMAC-SHA256.
     */
    public function verifyCheckoutSignature(
        string $razorpayOrderId,
        string $razorpayPaymentId,
        string $razorpaySignature
    ): bool {
        $keySecret = (string) $this->settings->get('razorpay_key_secret', '');
        if ($keySecret === '') {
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
        $webhookSecret = (string) $this->settings->get('razorpay_webhook_secret', '');
        if ($webhookSecret === '' || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $webhookSecret);

        return hash_equals($expected, $signature);
    }

    /**
     * Fetch authoritative payment details from Razorpay API.
     */
    public function fetchGatewayPayment(string $razorpayPaymentId): array
    {
        $keyId = (string) $this->settings->get('razorpay_key_id', '');
        $keySecret = (string) $this->settings->get('razorpay_key_secret', '');

        if ($keyId === '' || $keySecret === '') {
            throw new RuntimeException('Razorpay API credentials are not configured.');
        }

        $baseUrl = rtrim((string) config('services.razorpay.base_url', 'https://api.razorpay.com/v1'), '/');
        $response = Http::timeout(10)
            ->withBasicAuth($keyId, $keySecret)
            ->get("{$baseUrl}/payments/{$razorpayPaymentId}");

        if (! $response->successful()) {
            throw new RuntimeException('Unable to fetch Razorpay payment details: ' . $response->body());
        }

        return $response->json() ?? [];
    }

    /**
     * Process a verified successful payment atomically & idempotently.
     * Generates a single unique token and prevents duplicate payment processing.
     */
    public function processVerifiedPayment(
        string $razorpayOrderId,
        string $razorpayPaymentId,
        ?string $razorpaySignature = null,
        array $gatewayDetails = [],
        ?array $webhookPayload = null
    ): Payment {
        $result = DB::transaction(function () use (
            $razorpayOrderId,
            $razorpayPaymentId,
            $razorpaySignature,
            $gatewayDetails,
            $webhookPayload
        ): array {
            $payment = Payment::query()
                ->where('razorpay_order_id', $razorpayOrderId)
                ->lockForUpdate()
                ->firstOrFail();

            // Idempotency guard: never re-process an already verified/successful payment.
            if ($payment->status === Payment::STATUS_SUCCESS) {
                $existingOrder = Order::query()->with('token')->findOrFail($payment->order_id);
                $token = $existingOrder->token ?? $this->tokenService->generateForOrder($existingOrder);

                return [
                    'payment' => $payment,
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

            if (isset($gatewayDetails['status']) && $gatewayDetails['status'] !== 'captured') {
                throw new RuntimeException('Gateway payment is not in captured state.');
            }

            if (isset($gatewayDetails['order_id']) && $gatewayDetails['order_id'] !== $razorpayOrderId) {
                throw new RuntimeException('Gateway payment order ID mismatch.');
            }

            if (isset($gatewayDetails['currency']) && strtoupper((string) $gatewayDetails['currency']) !== 'INR') {
                throw new RuntimeException('Payment currency mismatch.');
            }

            // Validate amount if provided by gateway (Razorpay reports amount in paise).
            if (isset($gatewayDetails['amount'])) {
                $expectedPaise = (int) round((float) $order->total_amount * 100);
                if ((int) $gatewayDetails['amount'] !== $expectedPaise) {
                    throw new RuntimeException('Payment amount mismatch with order total.');
                }
            }

            $now = now();
            $payment->update([
                'razorpay_payment_id' => $razorpayPaymentId,
                'razorpay_signature' => $razorpaySignature ?? $payment->razorpay_signature,
                'payment_method' => $gatewayDetails['method'] ?? $payment->payment_method,
                'status' => Payment::STATUS_SUCCESS,
                'verified_at' => $now,
                'payment_date' => $now,
                'verification_payload' => ! empty($gatewayDetails) ? $gatewayDetails : $payment->verification_payload,
                'webhook_payload' => $webhookPayload ?? $payment->webhook_payload,
                'failure_reason' => null,
            ]);

            $order->update([
                'payment_status' => Payment::STATUS_SUCCESS,
                'order_status' => Order::STATUS_ORDER_RECEIVED,
                'paid_at' => $now,
            ]);

            $token = $this->tokenService->generateForOrder($order);

            return [
                'payment' => $payment->fresh(),
                'order' => $order->fresh('items'),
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

    /**
     * Complete a direct/counter order without Razorpay when no payment gateway is configured.
     * Stores the paid bill, generates a unique token, and dispatches print side effects.
     */
    public function completeDirectOrder(Order $order): Payment
    {
        $result = DB::transaction(function () use ($order): array {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $existingPayment = Payment::query()
                ->where('order_id', $lockedOrder->id)
                ->where('status', Payment::STATUS_SUCCESS)
                ->first();

            if ($existingPayment) {
                $token = $lockedOrder->token ?? $this->tokenService->generateForOrder($lockedOrder);

                return [
                    'payment' => $existingPayment,
                    'order' => $lockedOrder->fresh(['items', 'token']),
                    'token' => $token,
                    'newly_verified' => false,
                ];
            }

            $now = now();
            $payment = Payment::create([
                'order_id' => $lockedOrder->id,
                'amount' => $lockedOrder->total_amount,
                'currency' => 'INR',
                'payment_method' => 'direct',
                'status' => Payment::STATUS_SUCCESS,
                'verified_at' => $now,
                'payment_date' => $now,
            ]);

            $lockedOrder->update([
                'payment_status' => Payment::STATUS_SUCCESS,
                'order_status' => Order::STATUS_ORDER_RECEIVED,
                'paid_at' => $now,
            ]);

            $token = $this->tokenService->generateForOrder($lockedOrder);

            return [
                'payment' => $payment,
                'order' => $lockedOrder->fresh(['items', 'token']),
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
        ?array $webhookPayload = null
    ): ?Payment {
        return DB::transaction(function () use ($razorpayOrderId, $razorpayPaymentId, $reason, $webhookPayload): ?Payment {
            $payment = Payment::query()
                ->where('razorpay_order_id', $razorpayOrderId)
                ->lockForUpdate()
                ->first();

            if (! $payment || $payment->status === Payment::STATUS_SUCCESS) {
                return $payment;
            }

            $payment->update([
                'razorpay_payment_id' => $razorpayPaymentId ?? $payment->razorpay_payment_id,
                'status' => Payment::STATUS_FAILED,
                'failure_reason' => $reason,
                'payment_date' => now(),
                'webhook_payload' => $webhookPayload ?? $payment->webhook_payload,
            ]);

            $payment->order()->update([
                'payment_status' => Payment::STATUS_FAILED,
            ]);

            return $payment->fresh();
        });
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
                $order->token->update(['status' => 'cancelled']);
            }

            return $locked->fresh();
        });
    }

    private function dispatchPostPaymentSideEffects(Order $order, $token): void
    {
        if ($this->printerService->shouldAutoPrint($order)) {
            // ThermalPrinterService handles exceptions internally and routes to the event's spot printer/queue.
            $this->printerService->printTokenReceipt($order, $token, false);
        }
    }
}
