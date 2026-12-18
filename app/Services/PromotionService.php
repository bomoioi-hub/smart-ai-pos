<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Promotion;
use Illuminate\Support\Collection;

/**
 * Menghitung harga satuan (eceran/grosir) dan promosi terbaik untuk satu baris.
 * Bila ada beberapa promo aktif, sistem memilih yang memberi potongan terbesar
 * (promo tidak bertumpuk) agar perilakunya mudah dijelaskan ke pelanggan.
 */
class PromotionService
{
    protected ?Collection $active = null;

    public function activePromotions(): Collection
    {
        if ($this->active === null) {
            $this->active = Promotion::with('items')
                ->where('is_active', true)
                ->where('starts_at', '<=', now())
                ->where('ends_at', '>=', now())
                ->get();
        }

        return $this->active;
    }

    /** @return array{price: float, price_type: string} */
    public function unitPrice(Product $product, float $qty): array
    {
        if ($product->wholesale_price && $product->wholesale_min_qty && $qty >= (float) $product->wholesale_min_qty) {
            return ['price' => (float) $product->wholesale_price, 'price_type' => 'wholesale'];
        }

        return ['price' => (float) $product->selling_price, 'price_type' => 'retail'];
    }

    /** @return array{promotion: ?Promotion, discount: float, label: ?string} */
    public function bestPromotion(Product $product, float $qty, float $unitPrice, bool $isMember): array
    {
        $best = ['promotion' => null, 'discount' => 0.0, 'label' => null];
        $gross = $qty * $unitPrice;

        foreach ($this->activePromotions() as $promo) {
            if ($promo->member_only && ! $isMember) {
                continue;
            }
            if ($qty + 0.0005 < (float) $promo->min_qty) {
                continue;
            }
            if (! $this->appliesTo($promo, $product)) {
                continue;
            }
            $discount = match ($promo->type) {
                'percent' => $gross * min(100, (float) $promo->value) / 100,
                'fixed' => min($gross, (float) $promo->value * $qty),
                'special_price' => (float) $promo->value < $unitPrice ? ($unitPrice - (float) $promo->value) * $qty : 0,
                'bogo' => $this->bogoDiscount($promo, $qty, $unitPrice),
                default => 0,
            };
            $discount = round(min($discount, $gross));
            if ($discount > $best['discount']) {
                $best = ['promotion' => $promo, 'discount' => $discount, 'label' => $promo->name];
            }
        }

        return $best;
    }

    protected function appliesTo(Promotion $promo, Product $product): bool
    {
        foreach ($promo->items as $item) {
            if ($promo->scope === 'product' && $item->product_id === $product->id) {
                return true;
            }
            if ($promo->scope === 'category' && in_array($item->category_id, [$product->category_id, $product->subcategory_id], true)) {
                return true;
            }
        }

        return false;
    }

    /** Beli X gratis Y: tiap kelompok (X+Y) unit, Y unit gratis. */
    protected function bogoDiscount(Promotion $promo, float $qty, float $unitPrice): float
    {
        $buy = max(1, (int) $promo->buy_qty);
        $get = max(1, (int) $promo->get_qty);
        $free = intdiv((int) floor($qty), $buy + $get) * $get;

        return $free * $unitPrice;
    }
}
