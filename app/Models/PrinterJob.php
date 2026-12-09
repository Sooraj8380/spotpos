<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrinterJob extends Model
{
    use HasFactory;

    public const TYPE_TOKEN_RECEIPT = 'token_receipt';
    public const TYPE_ORDER_RECEIPT = 'order_receipt';
    public const TYPE_REPRINT_TOKEN = 'reprint_token';
    public const TYPE_REPRINT_ORDER = 'reprint_order';

    public const STATUS_PENDING = 'pending';
    public const STATUS_PRINTING = 'printing';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';

    public const DISPATCH_SERVER = 'server';
    public const DISPATCH_SPOT_PULL = 'spot_pull';

    protected $fillable = [
        'order_id',
        'token_id',
        'event_id',
        'job_type',
        'printer_name',
        'printer_connection',
        'dispatch_mode',
        'status',
        'payload',
        'error_message',
        'attempts',
        'printed_by',
        'printed_at',
        'claimed_at',
    ];

    protected $casts = [
        'attempts' => 'integer',
        'printed_at' => 'datetime',
        'claimed_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function token(): BelongsTo
    {
        return $this->belongsTo(Token::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function printedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'printed_by');
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_SUCCESS => 'badge-soft-success',
            self::STATUS_PENDING, self::STATUS_PRINTING => 'badge-soft-warning',
            self::STATUS_FAILED => 'badge-soft-danger',
            default => 'badge-soft-secondary',
        };
    }
}
