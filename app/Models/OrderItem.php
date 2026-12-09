<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'product_id',
        'product_name',
        'unit_price',
        'gst_percentage',
        'discount_percentage',
        'quantity',
        'discount_amount',
        'gst_amount',
        'line_total',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'gst_percentage' => 'decimal:2',
        'discount_percentage' => 'decimal:2',
        'quantity' => 'integer',
        'discount_amount' => 'decimal:2',
        'gst_amount' => 'decimal:2',
        'line_total' => 'decimal:2',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
