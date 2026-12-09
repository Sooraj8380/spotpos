<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
        'razorpay_order_id',
        'razorpay_payment_id',
        'razorpay_signature',
        'amount',
        'currency',
        'payment_method',
        'status',
        'refunded_amount',
        'refund_id',
        'refunded_at',
        'verified_at',
        'verification_payload',
        'webhook_payload',
        'failure_reason',
        'payment_date',
    ];

    protected $hidden = [
        'razorpay_signature',
        'verification_payload',
        'webhook_payload',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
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
