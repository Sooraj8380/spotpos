<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';
    public const STATUS_REFUNDED = 'refunded';

    public const STATUSES = [
        self::STATUS_PENDING => 'Pending',
        self::STATUS_SUCCESS => 'Success',
        self::STATUS_FAILED => 'Failed',
        self::STATUS_REFUNDED => 'Refunded',
    ];

    protected $fillable = [
        'order_id',
        'token_id',
        'token_number',
        'idempotency_key',
        'razorpay_order_id',
        'razorpay_payment_id',
        'razorpay_signature',
        'amount',
        'fee_amount',
        'tax_amount',
        'currency',
        'gateway_mode',
        'payment_method',
        'vpa',
        'bank',
        'wallet',
        'card_network',
        'card_last4',
        'card_type',
        'acquirer_rrn',
        'acquirer_upi_txn_id',
        'acquirer_auth_code',
        'payer_email',
        'payer_contact',
        'status',
        'gateway_status',
        'captured',
        'captured_at',
        'razorpay_created_at',
        'refunded_amount',
        'refund_id',
        'refunded_at',
        'verified_at',
        'verification_payload',
        'webhook_payload',
        'failure_reason',
        'error_code',
        'error_source',
        'error_step',
        'error_reason',
        'payment_date',
    ];

    protected $hidden = [
        'idempotency_key',
        'razorpay_signature',
        'verification_payload',
        'webhook_payload',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'fee_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'captured' => 'boolean',
        'captured_at' => 'datetime',
        'razorpay_created_at' => 'datetime',
        'refunded_at' => 'datetime',
        'verified_at' => 'datetime',
        'payment_date' => 'datetime',
        'verification_payload' => 'array',
        'webhook_payload' => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function token(): BelongsTo
    {
        return $this->belongsTo(Token::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(PaymentLog::class)->latest('id');
    }

    public function methodSummary(): string
    {
        $method = strtoupper((string) ($this->payment_method ?? ''));
        if ($method === '') {
            return '—';
        }

        if ($this->vpa) {
            return $method . ' (' . $this->vpa . ')';
        }

        if ($this->card_last4) {
            $cardParts = array_filter([$this->card_network, '•••• ' . $this->card_last4]);

            return $method . ' (' . implode(' ', $cardParts) . ')';
        }

        if ($this->bank) {
            return $method . ' (' . strtoupper($this->bank) . ')';
        }

        if ($this->wallet) {
            return $method . ' (' . strtoupper($this->wallet) . ')';
        }

        return $method;
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_SUCCESS => 'badge-soft-success',
            self::STATUS_PENDING => 'badge-soft-warning',
            self::STATUS_FAILED => 'badge-soft-danger',
            self::STATUS_REFUNDED => 'badge-soft-secondary',
            default => 'badge-soft-secondary',
        };
    }

    public function netAmount(): float
    {
        if ($this->status === self::STATUS_REFUNDED) {
            return max(0.0, (float) $this->amount - (float) $this->refunded_amount);
        }

        if ($this->status === self::STATUS_SUCCESS) {
            return (float) $this->amount;
        }

        return 0.0;
    }
}
