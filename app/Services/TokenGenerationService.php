<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Token;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TokenGenerationService
{
    /**
     * Generate a unique sequential token for an order after payment verification.
     * Event orders get independent sequential tokens per event (TKN-001, TKN-002, ...).
     * Non-event orders get sequential tokens per day.
     * Idempotent: if the order already has a token, it returns the existing token.
     */
    public function generateForOrder(Order $order): Token
    {
        return DB::transaction(function () use ($order): Token {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->payment_status !== Payment::STATUS_SUCCESS) {
                throw new RuntimeException('Token can only be generated after payment is successfully verified.');
            }

            $existing = Token::query()->where('order_id', $lockedOrder->id)->first();
            if ($existing) {
                if ($lockedOrder->token_number !== $existing->token_number) {
                    $lockedOrder->update(['token_number' => $existing->token_number]);
                }

                return $existing;
            }

            $today = now()->toDateString();
            $eventId = $lockedOrder->event_id;
            $tokenPrefix = 'TKN';

            if ($eventId) {
                // Serialize first-token generation for the same event.
                $event = Event::query()->whereKey($eventId)->lockForUpdate()->first();
                if ($event) {
                    $tokenPrefix = $event->resolvedTokenPrefix();
                }
                $tokenScope = 'event:' . $eventId;
            } else {
                $tokenScope = 'date:' . $today;
            }

            $lastSequence = (int) Token::query()
                ->where('token_scope', $tokenScope)
                ->lockForUpdate()
                ->max('sequence_number');

            $nextSequence = $lastSequence + 1;
            $tokenNumber = sprintf('%s-%03d', $tokenPrefix, $nextSequence);

            $token = Token::create([
                'order_id' => $lockedOrder->id,
                'event_id' => $eventId,
                'token_number' => $tokenNumber,
                'token_scope' => $tokenScope,
                'token_date' => $today,
                'sequence_number' => $nextSequence,
                'status' => Token::STATUS_ACTIVE,
                'issued_at' => now(),
                'printed_count' => 0,
            ]);

            $lockedOrder->update(['token_number' => $tokenNumber]);

            return $token;
        });
    }
}
