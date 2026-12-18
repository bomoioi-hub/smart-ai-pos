<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:2',
            'average_cost' => 'decimal:4',
            'selling_price' => 'decimal:2',
            'wholesale_price' => 'decimal:2',
            'wholesale_min_qty' => 'decimal:3',
            'stock' => 'decimal:3',
            'min_stock' => 'decimal:3',
            'max_stock' => 'decimal:3',
            'safety_stock' => 'decimal:3',
            'min_order_qty' => 'decimal:3',
            'track_expiry' => 'boolean',
            'allow_negative_stock' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo { return $this->belongsTo(Category::class); }
    public function subcategory(): BelongsTo { return $this->belongsTo(Category::class, 'subcategory_id'); }
    public function brand(): BelongsTo { return $this->belongsTo(Brand::class); }
    public function unit(): BelongsTo { return $this->belongsTo(Unit::class); }
    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class)->withPivot('supplier_sku', 'last_price')->withTimestamps();
    }
    public function stocks(): HasMany { return $this->hasMany(ProductStock::class); }
    public function batches(): HasMany { return $this->hasMany(StockBatch::class); }
    public function movements(): HasMany { return $this->hasMany(StockMovement::class); }
    public function saleItems(): HasMany { return $this->hasMany(SaleItem::class); }
    public function latestRecommendation(): HasOne
    {
        return $this->hasOne(AiRecommendation::class)->latestOfMany('generated_at');
    }

    /** Margin keuntungan (%) terhadap harga jual. */
    public function getMarginPercentAttribute(): float
    {
        $sell = (float) $this->selling_price;
        $cost = (float) ($this->average_cost > 0 ? $this->average_cost : $this->purchase_price);

        return $sell > 0 ? round(($sell - $cost) / $sell * 100, 2) : 0.0;
    }

    public function getStockStatusAttribute(): string
    {
        $stock = (float) $this->stock;
        if ($stock <= 0) {
            return 'out';
        }
        if ($stock <= (float) $this->min_stock) {
            return 'low';
        }
        if ((float) $this->max_stock > 0 && $stock > (float) $this->max_stock) {
            return 'over';
        }

        return 'ok';
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset($this->image) : null;
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function scopeLowStock(Builder $q): Builder
    {
        return $q->whereColumn('stock', '<=', 'min_stock')->where('stock', '>', 0);
    }

    public function scopeSearch(Builder $q, ?string $term): Builder
    {
        if (! $term) {
            return $q;
        }

        return $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")
            ->orWhere('code', 'like', "%{$term}%")
            ->orWhere('barcode', $term));
    }
}
