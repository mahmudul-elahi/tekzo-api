<?php

namespace App\Models\Order;

use App\Models\Care\PreOwnedCare;
use App\Models\Care\ProductCare;
use App\Models\Gift\GiftProductVariant;
use App\Models\PreOwned\PreOwned;
use App\Models\Product\Product;
use App\Models\Product\ProductVariant;
use App\Models\Product\Review;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'order_id',
    'product_id',
    'pre_owned_id',
    'product_variant_id',
    'gift_product_variant_id',
    'product_care_id',
    'pre_owned_care_id',
    'product_price',
    'final_price',
    'discount_type',
    'discount_value',
    'discount_amount',
    'discount_total',
    'quantity',
    'purchase_point',
    'status',
])]
class OrderList extends Model
{
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * The ordered product, also when it has since been deleted or switched off for online sale.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)
            ->withoutGlobalScopes(Product::AVAILABILITY_SCOPES);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id', 'id');
    }

    public function review()
    {
        return $this->hasOne(Review::class, 'order_detail_id', 'id');
    }

    public function preOwned()
    {
        return $this->belongsTo(PreOwned::class, 'pre_owned_id', 'id');
    }

    public function giftProductVariant()
    {
        return $this->belongsTo(GiftProductVariant::class, 'gift_product_variant_id', 'id');
    }

    public function productCare()
    {
        return $this->belongsTo(ProductCare::class, 'product_care_id', 'id');
    }

    /**
     * The line's own discount in taka: a percent of the line price, or a fixed amount per unit
     * (the same rule CartService::recalculate prices the cart with).
     */
    public function discountValue(): float
    {
        $gross = (float) $this->product_price * (int) $this->quantity;

        return match ($this->discount_type) {
            'percent' => round($gross * (float) $this->discount_amount / 100, 2),
            'fixed' => (float) $this->discount_amount * (int) $this->quantity,
            default => 0.0,
        };
    }

    /**
     * The line price after its own discount.
     */
    public function netPrice(): float
    {
        return max((float) $this->product_price * (int) $this->quantity - $this->discountValue(), 0);
    }

    /**
     * The Tekzo Care charge, a percent of the regular line price before its discount (product or pre-owned care).
     */
    public function careCharge(): float
    {
        $care = $this->pre_owned_id ? $this->preOwnedCare : $this->productCare;

        return round((float) $this->product_price * (int) $this->quantity * (float) ($care?->care?->value ?? 0) / 100, 2);
    }

    public function preOwnedCare()
    {
        return $this->belongsTo(PreOwnedCare::class, 'pre_owned_care_id', 'id');
    }
}
