<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Token extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_PREPARING = 'preparing';
    public const STATUS_READY = 'ready';
    public const STATUS_HOLD = 'hold';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_ACTIVE => 'Active',
        self::STATUS_PREPARING => 'Preparing',
        self::STATUS_READY => 'Ready',
        self::STATUS_HOLD => 'Hold',
        self::STATUS_COMPLETED => 'Completed',
        self::STATUS_CANCELLED => 'Cancelled',
    ];

    public const PENDING_STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_PREPARING,
        self::STATUS_READY,
    ];

    protected $fillable = [
        'order_id',
        'event_id',
        'token_number',
        'token_scope',
        'token_date',
        'sequence_number',
        'status',
        'issued_at',
        'printed_count',
        'last_printed_at',
    ];

    protected $casts = [
        'token_date' => 'date',
        'sequence_number' => 'integer',
        'issued_at' => 'datetime',
        'printed_count' => 'integer',
        'last_printed_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function printerJobs(): HasMany
    {
        return $this->hasMany(PrinterJob::class)->latest();
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'badge-soft-primary',
            self::STATUS_PREPARING => 'badge-soft-purple',
            self::STATUS_READY => 'badge-soft-teal',
            self::STATUS_HOLD => 'badge-soft-warning',
            self::STATUS_COMPLETED => 'badge-soft-success',
            self::STATUS_CANCELLED => 'badge-soft-danger',
            default => 'badge-soft-secondary',
        };
    }

    public function isDelivered(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isOnHold(): bool
    {
        return $this->status === self::STATUS_HOLD;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function deliveryStatus(): string
    {
        return match ($this->status) {
            self::STATUS_COMPLETED => 'delivered',
            self::STATUS_HOLD => 'hold',
            self::STATUS_CANCELLED => 'cancelled',
            default => 'pending',
        };
    }

    public function deliveryStatusLabel(): string
    {
        return match ($this->deliveryStatus()) {
            'delivered' => 'Delivered',
            'hold' => 'Hold',
            'cancelled' => 'Cancelled',
            default => 'Pending',
        };
    }
}
