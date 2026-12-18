<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use HasFactory;

    public const STATUS_PAYMENT_PENDING = 'payment_pending';
    public const STATUS_PAID = 'paid';
    public const STATUS_ORDER_RECEIVED = 'order_received';
    public const STATUS_PREPARING = 'preparing';
    public const STATUS_READY_FOR_COLLECTION = 'ready_for_collection';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_REFUNDED = 'refunded';

    public const WHATSAPP_STATUS_PENDING = 'pending';
    public const WHATSAPP_STATUS_SENT = 'sent';
    public const WHATSAPP_STATUS_FAILED = 'failed';

    public const ORDER_STATUSES = [
        self::STATUS_PAYMENT_PENDING => 'Payment Pending',
        self::STATUS_PAID => 'Paid',
        self::STATUS_ORDER_RECEIVED => 'Order Received',
        self::STATUS_PREPARING => 'Preparing',
        self::STATUS_READY_FOR_COLLECTION => 'Ready for Collection',
        self::STATUS_COMPLETED => 'Completed',
        self::STATUS_CANCELLED => 'Cancelled',
        self::STATUS_REFUNDED => 'Refunded',
    ];

    public const PAYMENT_STATUSES = [
        Payment::STATUS_SUCCESS => 'Payment Successful',
        Payment::STATUS_PENDING => 'Payment Pending',
        Payment::STATUS_FAILED => 'Payment Failed',
        Payment::STATUS_REFUNDED => 'Refunded',
    ];

    protected $fillable = [
        'event_id',
        'order_number',
        'token_number',
        'customer_name',
        'customer_mobile',
        'total_products',
        'subtotal',
        'gst_amount',
        'discount_amount',
        'total_amount',
        'payment_status',
        'order_status',
        'notes',
        'source',
        'ordered_at',
        'paid_at',
        'completed_at',
        'whatsapp_status',
        'whatsapp_sent_at',
        'whatsapp_request_id',
        'whatsapp_error',
    ];

    protected $casts = [
        'total_products' => 'integer',
        'subtotal' => 'decimal:2',
        'gst_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'ordered_at' => 'datetime',
        'paid_at' => 'datetime',
        'completed_at' => 'datetime',
        'whatsapp_sent_at' => 'datetime',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    public function token(): HasOne
    {
        return $this->hasOne(Token::class);
    }

    public function printerJobs(): HasMany
    {
        return $this->hasMany(PrinterJob::class)->latest();
    }

    public function isPaid(): bool
    {
        return $this->payment_status === Payment::STATUS_SUCCESS;
    }

    /**
     * Pre-GST subtotal after product discounts so Subtotal + GST equals total_amount.
     */
    public function netSubtotal(): float
    {
        return round(max(0.0, (float) $this->subtotal - (float) $this->discount_amount), 2);
    }

    /**
     * Validate whether this order can manually transition to the given order status.
     * Returns null when valid, or a human-readable rejection reason when blocked.
     */
    public function orderStatusTransitionError(string $newStatus): ?string
    {
        if (! array_key_exists($newStatus, self::ORDER_STATUSES)) {
            return 'Invalid order status selected.';
        }

        if ($newStatus === self::STATUS_PAID) {
            return 'Orders cannot be manually marked as Paid without verified gateway payment.';
        }

        if ($newStatus === self::STATUS_PAYMENT_PENDING) {
            return 'Order status cannot be manually set to Payment Pending.';
        }

        if ($newStatus === self::STATUS_REFUNDED) {
            return 'Orders can only be marked as Refunded via payment refund processing.';
        }

        if ($this->payment_status === Payment::STATUS_REFUNDED || $this->order_status === self::STATUS_REFUNDED) {
            return 'Refunded orders cannot be transitioned to another status.';
        }

        if ($this->order_status === self::STATUS_CANCELLED && $newStatus !== self::STATUS_CANCELLED) {
            return 'Cancelled orders cannot be reopened or marked as ' . self::ORDER_STATUSES[$newStatus] . '.';
        }

        if (! $this->isPaid()) {
            if ($newStatus === self::STATUS_CANCELLED) {
                return null;
            }

            return 'Unpaid orders cannot be marked as ' . self::ORDER_STATUSES[$newStatus] . ' without verified payment.';
        }

        if ($this->order_status === self::STATUS_COMPLETED && $newStatus !== self::STATUS_COMPLETED) {
            return 'Completed orders cannot be reverted to ' . self::ORDER_STATUSES[$newStatus] . '.';
        }

        return null;
    }

    public function orderStatusLabel(): string
    {
        return self::ORDER_STATUSES[$this->order_status] ?? ucfirst(str_replace('_', ' ', $this->order_status));
    }

    public function orderStatusBadgeClass(): string
    {
        return match ($this->order_status) {
            self::STATUS_PAYMENT_PENDING => 'badge-soft-warning',
            self::STATUS_PAID => 'badge-soft-info',
            self::STATUS_ORDER_RECEIVED => 'badge-soft-primary',
            self::STATUS_PREPARING => 'badge-soft-purple',
            self::STATUS_READY_FOR_COLLECTION => 'badge-soft-teal',
            self::STATUS_COMPLETED => 'badge-soft-success',
            self::STATUS_CANCELLED => 'badge-soft-danger',
            self::STATUS_REFUNDED => 'badge-soft-secondary',
            default => 'badge-soft-secondary',
        };
    }

    public function paymentStatusLabel(): string
    {
        return self::PAYMENT_STATUSES[$this->payment_status] ?? ucfirst((string) $this->payment_status);
    }

    public function paymentStatusBadgeClass(): string
    {
        return match ($this->payment_status) {
            Payment::STATUS_SUCCESS => 'badge-soft-success',
            Payment::STATUS_PENDING => 'badge-soft-warning',
            Payment::STATUS_FAILED => 'badge-soft-danger',
            Payment::STATUS_REFUNDED => 'badge-soft-secondary',
            default => 'badge-soft-secondary',
        };
    }
}
