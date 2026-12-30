<?php

declare(strict_types=1);

namespace App\Models\PreOwned;

use App\Models\Care\PreOwnedCare;
use App\Models\Gift\GiftProduct;
use App\Models\Product\Product;
use App\Models\Product\ProductVariant;
use App\Support\PriceCalculator;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PreOwned extends Model
{
    use SoftDeletes;

    /**
     * What staff type when a phone has no warranty, in lower case, letters and digits only.
     *
     * @var list<string>
     */
    private const array NO_WARRANTY_TEXTS = [
        '', '0', 'n', 'o', 'x', 'no', 'na', 'nil', 'none', 'null', 'not',
        'nowarranty', 'withoutwarranty', 'notavailable', 'notapplicable', 'না', 'নেই', 'নাই',
    ];

    public $casts = [
        'price' => 'float',
        'booking_amount' => 'float',
        'purchase_point' => 'float',
        'is_sold' => 'boolean',
        'box' => 'boolean',
    ];

    /**
     * Staff typed it both as "88" and "88%". The website adds the sign itself.
     *
     * @return Attribute<?string, never>
     */
    protected function batteryHealth(): Attribute
    {
        return Attribute::get(fn (?string $value): ?string => $value === null ? null : rtrim($value, '% '));
    }

    /**
     * The website shows any text here as a warranty, so "no" or "n/a" has to be null.
     *
     * @return Attribute<?string, never>
     */
    protected function officialServiceWarranty(): Attribute
    {
        return Attribute::get(function (?string $value): ?string {
            $text = mb_strtolower((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', (string) $value));

            return in_array($text, self::NO_WARRANTY_TEXTS, true) ? null : $value;
        });
    }

    /**
     * What the customer pays for this unit, its discount taken off.
     */
    public function finalPrice(): float
    {
        $discount = (float) ($this->discount_amount ?? 0);

        return PriceCalculator::finalPrice(
            (float) ($this->price ?? 0),
            $this->discount_type === 'percent' ? $discount : 0,
            $this->discount_type === 'fixed' ? $discount : 0,
        );
    }

    /**
     * The model this unit is one of. Switching a product off for online sale stops the new one
     * from being sold; its used units stay on sale, so only a deleted product is left out.
     */
    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'id')
            ->withoutGlobalScope('isEcommerce');
    }

    public function attributes()
    {
        return $this->hasMany(PreOwnedAttribute::class, 'pre_owned_id', 'id');
    }

    public function images()
    {
        return $this->hasMany(PreOwnedImage::class, 'pre_owned_id', 'id');
    }

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id', 'id');
    }

    public function cares()
    {
        return $this->hasMany(PreOwnedCare::class, 'pre_owned_id', 'id');
    }

    public function gift()
    {
        return $this->hasOne(GiftProduct::class, 'pre_owned_id', 'id');
    }
}
