<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Payment;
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
     * Server-side signature & payment verification endpoint.
     * Never trusts frontend success alone.
     */
    public function verify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'razorpay_order_id' => ['required', 'string', 'max:100'],
            'razorpay_payment_id' => ['required', 'string', 'max:100'],
            'razorpay_signature' => ['required', 'string', 'max:255'],
        ]);

        $isSignatureValid = $this->razorpayService->verifyCheckoutSignature(
            $validated['razorpay_order_id'],
            $validated['razorpay_payment_id'],
            $validated['razorpay_signature']
        );

        if (! $isSignatureValid) {
            return response()->json([
                'message' => 'Payment verification failed: invalid signature.',
            ], 422);
        }

        $gatewayDetails = [];
        try {
            $gatewayDetails = $this->razorpayService->fetchGatewayPayment($validated['razorpay_payment_id']);
            $gatewayStatus = $gatewayDetails['status'] ?? null;

            if ($gatewayStatus === 'failed') {
                $this->razorpayService->markPaymentFailed(
                    $validated['razorpay_order_id'],
                    $validated['razorpay_payment_id'],
                    $gatewayDetails['error_description'] ?? 'Gateway reported failed payment.'
                );

                return response()->json([
                    'message' => 'Payment failed at payment gateway.',
                ], 422);
            }

            if ($gatewayStatus !== 'captured') {
                return response()->json([
                    'message' => 'Payment has not been captured by the payment gateway yet.',
                ], 422);
            }
        } catch (Throwable $e) {
            // In case outbound gateway lookup fails transiently, signature verification already passed;
            // webhook verification remains authoritative for final capture reconciliation.
            Log::warning('Transient Razorpay gateway lookup failure during checkout verify', [
                'razorpay_order_id' => $validated['razorpay_order_id'],
                'razorpay_payment_id' => $validated['razorpay_payment_id'],
                'error' => $e->getMessage(),
            ]);
            $gatewayDetails = ['lookup_note' => 'Gateway status verification deferred.'];
        }

        $payment = $this->razorpayService->processVerifiedPayment(
            $validated['razorpay_order_id'],
            $validated['razorpay_payment_id'],
            $validated['razorpay_signature'],
            $gatewayDetails
        );

        $order = $payment->order()->with(['token', 'items', 'event:id,code,name,place'])->first();

        return response()->json([
            'message' => 'Payment verified successfully.',
            'data' => [
                'payment' => $payment,
                'order' => $order,
                'tracking_token' => $order ? QrOrderingController::generateTrackingToken($order) : null,
            ],
        ]);
    }

    /**
     * Secure Razorpay Webhook handler with HMAC-SHA256 verification.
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

        $event = $payload['event'] ?? '';
        $paymentEntity = $payload['payload']['payment']['entity'] ?? [];

        if ($event === 'payment.captured' && ! empty($paymentEntity['order_id']) && ! empty($paymentEntity['id'])) {
            $this->razorpayService->processVerifiedPayment(
                $paymentEntity['order_id'],
                $paymentEntity['id'],
                null,
                $paymentEntity,
                $payload
            );
        } elseif ($event === 'payment.failed' && ! empty($paymentEntity['order_id'])) {
            $this->razorpayService->markPaymentFailed(
                $paymentEntity['order_id'],
                $paymentEntity['id'] ?? null,
                $paymentEntity['error_description'] ?? 'Payment failed (webhook)',
                $payload
            );
        } elseif ($event === 'refund.processed') {
            $refundEntity = $payload['payload']['refund']['entity'] ?? [];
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
