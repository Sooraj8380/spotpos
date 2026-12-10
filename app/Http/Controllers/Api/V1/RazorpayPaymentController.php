<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\PaymentLog;
use App\Services\RazorpayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class RazorpayPaymentController extends Controller
{
    public function __construct(private readonly RazorpayService $razorpayService)
    {
    }

    /**
     * Server-side signature & gateway capture verification endpoint.
     * Fails closed: tokens are generated ONLY after Razorpay confirms captured payment.
     */
    public function verify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'razorpay_order_id' => ['required', 'string', 'max:100'],
            'razorpay_payment_id' => ['required', 'string', 'max:100'],
            'razorpay_signature' => ['required', 'string', 'max:255'],
            'tracking_token' => ['nullable', 'string', 'max:128'],
        ]);

        $payment = Payment::query()
            ->with('order')
            ->where('razorpay_order_id', $validated['razorpay_order_id'])
            ->first();

        if (! $payment || ! $payment->order) {
            return response()->json([
                'message' => 'Payment order record not found.',
            ], 404);
        }

        if (! empty($validated['tracking_token'])) {
            $expectedTrackingToken = QrOrderingController::generateTrackingToken($payment->order);
            if (! hash_equals($expectedTrackingToken, (string) $validated['tracking_token'])) {
                return response()->json([
                    'message' => 'Unauthorized payment verification request.',
                ], 403);
            }
        }

        $isSignatureValid = $this->razorpayService->verifyCheckoutSignature(
            $validated['razorpay_order_id'],
            $validated['razorpay_payment_id'],
            $validated['razorpay_signature']
        );

        if (! $isSignatureValid) {
            $this->razorpayService->recordLog([
                'payment_id' => $payment->id,
                'order_id' => $payment->order_id,
                'source' => 'checkout_verify',
                'event_type' => 'signature.invalid',
                'razorpay_order_id' => $validated['razorpay_order_id'],
                'razorpay_payment_id' => $validated['razorpay_payment_id'],
                'http_status' => 422,
                'ip_address' => $request->ip(),
            ]);

            return response()->json([
                'message' => 'Payment verification failed: invalid signature.',
            ], 422);
        }

        if ($payment->status === Payment::STATUS_SUCCESS) {
            $order = $payment->order()->with(['token', 'items', 'event:id,code,name,place', 'latestPayment'])->first();

            return response()->json([
                'message' => 'Payment already verified.',
                'data' => [
                    'payment' => $payment->fresh('token'),
                    'order' => $order,
                    'token' => $order?->token,
                    'tracking_token' => $order ? QrOrderingController::generateTrackingToken($order) : null,
                ],
            ]);
        }

        try {
            $gatewayDetails = $this->razorpayService->fetchGatewayPayment(
                $validated['razorpay_payment_id'],
                $payment,
                'checkout_verify',
                $request->ip()
            );

            $gatewayStatus = $gatewayDetails['status'] ?? null;

            if ($gatewayStatus === 'authorized') {
                $expectedPaise = (int) round((float) $payment->order->total_amount * 100);
                $gatewayDetails = $this->razorpayService->captureGatewayPayment(
                    $validated['razorpay_payment_id'],
                    $expectedPaise,
                    strtoupper((string) ($payment->currency ?: 'INR')),
                    $payment,
                    'checkout_verify',
                    $request->ip()
                );
                $gatewayStatus = $gatewayDetails['status'] ?? null;
            }
        } catch (Throwable $e) {
            Log::warning('Razorpay gateway lookup/capture failed during checkout verify', [
                'razorpay_order_id' => $validated['razorpay_order_id'],
                'razorpay_payment_id' => $validated['razorpay_payment_id'],
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Unable to confirm payment with Razorpay right now. Please wait a moment or click Retry Verification.',
                'pending_verification' => true,
            ], 503);
        }

        $gatewayStatus = $gatewayDetails['status'] ?? null;

        if ($gatewayStatus === 'failed') {
            $this->razorpayService->markPaymentFailed(
                $validated['razorpay_order_id'],
                $validated['razorpay_payment_id'],
                $gatewayDetails['error_description'] ?? 'Gateway reported failed payment.',
                null,
                $gatewayDetails,
                'checkout_verify',
                $request->ip()
            );

            return response()->json([
                'message' => $gatewayDetails['error_description'] ?? 'Payment failed at payment gateway.',
            ], 422);
        }

        if ($gatewayStatus !== 'captured') {
            return response()->json([
                'message' => 'Payment has not been captured by the payment gateway yet (status: ' . ($gatewayStatus ?? 'unknown') . ').',
            ], 422);
        }

        try {
            $verifiedPayment = $this->razorpayService->processVerifiedPayment(
                $validated['razorpay_order_id'],
                $validated['razorpay_payment_id'],
                $validated['razorpay_signature'],
                $gatewayDetails,
                null,
                'checkout_verify',
                $request->ip()
            );
        } catch (Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        $order = $verifiedPayment->order()->with(['token', 'items', 'event:id,code,name,place', 'latestPayment'])->first();

        return response()->json([
            'message' => 'Payment verified successfully.',
            'data' => [
                'payment' => $verifiedPayment->load('token'),
                'order' => $order,
                'token' => $order?->token,
                'tracking_token' => $order ? QrOrderingController::generateTrackingToken($order) : null,
            ],
        ]);
    }

    /**
     * Secure Razorpay Webhook handler with HMAC-SHA256 verification and event deduplication.
     */
    public function webhook(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = (string) $request->header('X-Razorpay-Signature', '');

        if (! $this->razorpayService->verifyWebhookSignature($rawBody, $signature)) {
            return response()->json(['message' => 'Invalid webhook signature.'], 401);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return response()->json(['message' => 'Malformed webhook payload.'], 400);
        }

        $eventId = trim((string) $request->header('X-Razorpay-Event-Id', ''));
        if ($eventId !== '' && PaymentLog::query()->where('razorpay_event_id', $eventId)->exists()) {
            return response()->json(['status' => 'duplicate_ignored']);
        }

        $event = (string) ($payload['event'] ?? '');
        $paymentEntity = $payload['payload']['payment']['entity'] ?? [];
        $refundEntity = $payload['payload']['refund']['entity'] ?? [];
        $orderEntity = $payload['payload']['order']['entity'] ?? [];

        $rzpOrderId = $paymentEntity['order_id'] ?? ($orderEntity['id'] ?? null);
        $rzpPaymentId = $paymentEntity['id'] ?? ($refundEntity['payment_id'] ?? null);
        $paymentRecord = $rzpOrderId
            ? Payment::query()->where('razorpay_order_id', $rzpOrderId)->first()
            : ($rzpPaymentId ? Payment::query()->where('razorpay_payment_id', $rzpPaymentId)->first() : null);

        $this->razorpayService->recordLog([
            'payment_id' => $paymentRecord?->id,
            'order_id' => $paymentRecord?->order_id,
            'source' => 'webhook',
            'event_type' => $event !== '' ? $event : 'webhook.received',
            'razorpay_event_id' => $eventId !== '' ? $eventId : null,
            'razorpay_order_id' => $rzpOrderId,
            'razorpay_payment_id' => $rzpPaymentId,
            'http_status' => 200,
            'response_payload' => $payload,
            'ip_address' => $request->ip(),
        ]);

        if (in_array($event, ['payment.captured', 'order.paid'], true) && ! empty($paymentEntity['order_id']) && ! empty($paymentEntity['id'])) {
            $this->razorpayService->processVerifiedPayment(
                $paymentEntity['order_id'],
                $paymentEntity['id'],
                null,
                $paymentEntity,
                $payload,
                'webhook',
                $request->ip()
            );
        } elseif ($event === 'payment.failed' && ! empty($paymentEntity['order_id'])) {
            $this->razorpayService->markPaymentFailed(
                $paymentEntity['order_id'],
                $paymentEntity['id'] ?? null,
                $paymentEntity['error_description'] ?? 'Payment failed (webhook)',
                $payload,
                $paymentEntity,
                'webhook',
                $request->ip()
            );
        } elseif ($event === 'refund.processed') {
            $razorpayPaymentId = $refundEntity['payment_id'] ?? null;
            if ($razorpayPaymentId) {
                $payment = Payment::query()->where('razorpay_payment_id', $razorpayPaymentId)->first();
                if ($payment) {
                    $refundAmount = ((float) ($refundEntity['amount'] ?? 0)) / 100;
                    $this->razorpayService->recordRefund(
                        $payment,
                        $refundAmount > 0 ? $refundAmount : (float) $payment->amount,
                        $refundEntity['id'] ?? null,
                        $payload
                    );
                }
            }
        }

        return response()->json(['status' => 'ok']);
    }
}
