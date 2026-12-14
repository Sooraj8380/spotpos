<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrinterJob extends Model
{
    use HasFactory;

    private const BASE64_PAYLOAD_PREFIX = 'base64:';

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

    /**
     * Store binary ESC/POS payloads (such as raster logo bytes) as ASCII base64 in
     * utf8mb4 LONGTEXT columns while transparently returning raw bytes on read.
     */
    protected function payload(): Attribute
    {
        return Attribute::make(
            get: function (?string $value): ?string {
                if ($value === null || ! str_starts_with($value, self::BASE64_PAYLOAD_PREFIX)) {
                    return $value;
                }

                $decoded = base64_decode(substr($value, strlen(self::BASE64_PAYLOAD_PREFIX)), true);

                return $decoded !== false ? $decoded : $value;
            },
            set: function (?string $value): ?string {
                if ($value === null || $value === '') {
                    return $value;
                }

                if (preg_match('/[\x80-\xFF]/', $value) === 1 || str_starts_with($value, self::BASE64_PAYLOAD_PREFIX)) {
                    return self::BASE64_PAYLOAD_PREFIX . base64_encode($value);
                }

                return $value;
            }
        );
    }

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
