<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductVariant extends Model
{
    protected $fillable = [
        'product_id',
        'sku',
        'barcode',
        'manager_barcode',
        'title',
        'option_values',
        'weight_grams',
        'cost_price',
        'cost_currency_code',
        'is_active',
    ];

    protected $casts = [
        'option_values' => 'array',
        'cost_price' => 'decimal:4',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::created(function (self $variant): void {
            $variant->ensureBarcode();
        });
    }

    /**
     * Assign a deterministic Code 128 payload when a variant has no barcode.
     *
     * The value is persisted once and never recalculated for an existing
     * barcode. The variant ID makes generated values stable and unique.
     */
    public function ensureBarcode(): void
    {
        if (filled($this->barcode) || !$this->exists) {
            return;
        }

        $base = 'KHAM' . str_pad((string) $this->getKey(), 8, '0', STR_PAD_LEFT);
        $candidate = $base;
        $suffix = 1;

        while (static::query()
            ->where('barcode', $candidate)
            ->where('id', '<>', $this->getKey())
            ->exists()) {
            $candidate = $base . '-' . $suffix++;
        }

        $this->forceFill(['barcode' => $candidate])->saveQuietly();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ProductMarketPrice::class, 'variant_id');
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(InventoryStock::class, 'variant_id');
    }
}
