<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Services\RazorpayService;
use Illuminate\Console\Command;
use Throwable;

class ReconcilePendingPayments extends Command
{
    protected $signature = 'payments:reconcile {--minutes=5 : Minimum age in minutes before checking pending payments} {--expire-minutes=45 : Mark unpaid abandoned orders as failed after N minutes}';

    protected $description = 'Reconcile pending Razorpay payments against the gateway API and expire abandoned unpaid orders';

    public function handle(RazorpayService $razorpayService): int
    {
        if (! $razorpayService->isConfigured()) {
            $this->warn('Razorpay credentials are not configured in .env.');

            return self::SUCCESS;
        }

        $minAge = max(1, (int) $this->option('minutes'));
        $expireAge = max($minAge + 5, (int) $this->option('expire-minutes'));
        $cutoff = now()->subMinutes($minAge);
        $expireCutoff = now()->subMinutes($expireAge);

        $pendingPayments = Payment::query()
            ->with('order')
            ->where('status', Payment::STATUS_PENDING)
            ->whereNotNull('razorpay_order_id')
            ->where('created_at', '<=', $cutoff)
            ->orderBy('id')
            ->limit(50)
            ->get();

        $verified = 0;
        $failed = 0;

        foreach ($pendingPayments as $payment) {
            try {
                $attempts = $razorpayService->fetchGatewayOrderPayments(
                    $payment->razorpay_order_id,
                    $payment,
                    'reconcile'
                );

                $captured = collect($attempts)->firstWhere('status', 'captured');
                if ($captured && ! empty($captured['id'])) {
                    $razorpayService->processVerifiedPayment(
                        $payment->razorpay_order_id,
                        $captured['id'],
                        null,
                        $captured,
                        null,
                        'reconcile'
                    );
                    $verified++;
                    continue;
                }

                $authorized = collect($attempts)->firstWhere('status', 'authorized');
                if ($authorized && ! empty($authorized['id']) && $payment->order) {
                    $expectedPaise = (int) round((float) $payment->order->total_amount * 100);
                    $capturedAuth = $razorpayService->captureGatewayPayment(
                        $authorized['id'],
                        $expectedPaise,
                        strtoupper((string) ($payment->currency ?: 'INR')),
                        $payment,
                        'reconcile'
                    );
                    if (($capturedAuth['status'] ?? null) === 'captured') {
                        $razorpayService->processVerifiedPayment(
                            $payment->razorpay_order_id,
                            $authorized['id'],
                            null,
                            $capturedAuth,
                            null,
                            'reconcile'
                        );
                        $verified++;
                        continue;
                    }
                }

                $failedAttempt = collect($attempts)->firstWhere('status', 'failed');
                if ($failedAttempt && $payment->created_at->lte($expireCutoff)) {
                    $razorpayService->markPaymentFailed(
                        $payment->razorpay_order_id,
                        $failedAttempt['id'] ?? null,
                        $failedAttempt['error_description'] ?? 'Payment failed at gateway.',
                        null,
                        $failedAttempt,
                        'reconcile'
                    );
                    $failed++;
                } elseif (empty($attempts) && $payment->created_at->lte($expireCutoff)) {
                    $razorpayService->markPaymentFailed(
                        $payment->razorpay_order_id,
                        null,
                        'Payment window expired without completion.',
                        null,
                        null,
                        'reconcile'
                    );
                    $failed++;
                }
            } catch (Throwable $e) {
                $this->error("Failed reconciling payment #{$payment->id}: {$e->getMessage()}");
            }
        }

        $this->info("Reconciled {$pendingPayments->count()} pending payment(s): {$verified} verified, {$failed} expired/failed.");

        return self::SUCCESS;
    }
}
