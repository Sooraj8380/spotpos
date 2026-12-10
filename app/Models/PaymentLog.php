<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentLog extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'payment_id',
        'order_id',
        'source',
        'event_type',
        'razorpay_event_id',
        'razorpay_order_id',
        'razorpay_payment_id',
        'http_status',
        'request_payload',
        'response_payload',
        'ip_address',
        'created_at',
    ];

    protected $casts = [
        'http_status' => 'integer',
        'request_payload' => 'array',
        'response_payload' => 'array',
        'created_at' => 'datetime',
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
