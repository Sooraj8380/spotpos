<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasFactory;

    public const STOCK_IN_STOCK = 'in_stock';
    public const STOCK_OUT_OF_STOCK = 'out_of_stock';

    public const STOCK_STATUSES = [
        self::STOCK_IN_STOCK => 'In Stock',
        self::STOCK_OUT_OF_STOCK => 'Out of Stock',
    ];

    protected $fillable = [
        'name',
        'slug',
        'image',
        'price',
        'gst_percentage',
        'discount_percentage',
        'description',
        'stock_status',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'gst_percentage' => 'decimal:2',
        'discount_percentage' => 'decimal:2',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (Product $product): void {
            if (empty($product->slug)) {
                $base = Str::slug($product->name);
                $product->slug = $base . '-' . Str::lower(Str::random(5));
            }
        });
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function events(): BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'event_product')
            ->withPivot(['stock_status'])
            ->withTimestamps();
    }

    public function hasOrders(): bool
    {
        return $this->orderItems()->exists();
    }

    public function scopeInStock(Builder $query): Builder
    {
        return $query->where('stock_status', self::STOCK_IN_STOCK);
    }

    public function scopeOutOfStock(Builder $query): Builder
    {
        return $query->where('stock_status', self::STOCK_OUT_OF_STOCK);
    }

    public function scopeAvailableForOrdering(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('stock_status', self::STOCK_IN_STOCK);
    }

    public function isInStock(): bool
    {
        return $this->stock_status === self::STOCK_IN_STOCK;
    }

    public function isAvailableForOrdering(): bool
    {
        return $this->is_active && $this->isInStock();
    }

    public function isAvailableForEvent(?string $pivotStockStatus): bool
    {
        return $this->is_active && $pivotStockStatus === self::STOCK_IN_STOCK;
    }

    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image) {
            return null;
        }

        if (Str::startsWith($this->image, ['http://', 'https://'])) {
            return $this->image;
        }

        return Storage::disk('public')->url($this->image);
    }

    /**
     * Compute single-unit discounted base price, GST, and final unit total.
     */
    public function calculateUnitPricing(): array
    {
        $price = (float) $this->price;
        $discountPct = (float) $this->discount_percentage;
        $gstPct = (float) $this->gst_percentage;

        $discountAmount = round($price * ($discountPct / 100), 2);
        $taxableAmount = round(max(0, $price - $discountAmount), 2);
        $gstAmount = round($taxableAmount * ($gstPct / 100), 2);
        $finalPrice = round($taxableAmount + $gstAmount, 2);

        return [
            'unit_price' => $price,
            'discount_amount' => $discountAmount,
            'taxable_amount' => $taxableAmount,
            'gst_amount' => $gstAmount,
            'final_unit_price' => $finalPrice,
        ];
    }
}
