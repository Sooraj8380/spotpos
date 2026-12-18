<?php

namespace App\Jobs;

use App\Models\Order;
use App\Services\Msg91WhatsAppService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendOrderWhatsAppConfirmation implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly int $orderId,
        public readonly bool $force = false
    ) {
        $this->afterCommit();
    }

    public function handle(Msg91WhatsAppService $whatsAppService): void
    {
        $order = Order::query()
            ->with(['items', 'token', 'event'])
            ->find($this->orderId);

        if (! $order || ! $whatsAppService->shouldSendForOrder($order, $this->force)) {
            return;
        }

        $whatsAppService->sendOrderConfirmation($order, $order->token, $this->force, true);
    }

    public function failed(Throwable $exception): void
    {
        Order::query()
            ->whereKey($this->orderId)
            ->whereNull('whatsapp_sent_at')
            ->update([
                'whatsapp_status' => Order::WHATSAPP_STATUS_FAILED,
                'whatsapp_error' => mb_substr($exception->getMessage(), 0, 1000),
            ]);

        Log::error('SendOrderWhatsAppConfirmation job failed permanently', [
            'order_id' => $this->orderId,
            'error' => $exception->getMessage(),
        ]);
    }
}
