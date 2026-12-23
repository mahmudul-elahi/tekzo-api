<?php

declare(strict_types=1);

namespace App\Support\Filters\Product;

use Carbon\Carbon;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The price a product card shows (the API's final_price) as a correlated sub-query on products.
 *
 * Listings filter and sort on it, so it must pick the same row and discount as the card:
 * the variant from Product::stockVariant() + ProductVariant::scopeOrderByLowestPrice(), and
 * the offer from Product::offerProduct(). It is NULL when the product has no real price.
 */
class ProductDisplayPrice
{
    private const float MAX_PRICE = 999999999999;

    private const string VARIANT_PRICE = 'CASE
        WHEN vp.discount_percent > 0 THEN vp.max_retail_price - (vp.max_retail_price * vp.discount_percent / 100)
        WHEN vp.discount_fixed > 0 THEN vp.max_retail_price - vp.discount_fixed
        ELSE vp.max_retail_price
    END';

    /**
     * @param  array<int, int>|null  $offerIds  only use the discount of these offers (flash sale cards)
     */
    public static function query(?array $offerIds = null): Builder
    {
        $now = Carbon::now('Asia/Dhaka')->format('Y-m-d H:i:s');

        $activeOfferProduct = DB::table('offer_products as candidate')
            ->select('candidate.id')
            ->join('offers', 'offers.id', '=', 'candidate.offer_id')
            ->whereColumn('candidate.product_id', 'pv.product_id')
            ->where('offers.is_active', 1)
            ->where('offers.start_at', '<=', $now)
            ->where('offers.end_at', '>=', $now)
            ->when($offerIds !== null, fn (Builder $query) => $query->whereIn('offers.id', $offerIds))
            ->orderByRaw('CASE WHEN candidate.product_variant_id IS NOT NULL AND candidate.discount_amount > 0 THEN 0 ELSE 1 END')
            ->orderBy('candidate.id')
            ->limit(1);

        $variantPrice = self::VARIANT_PRICE;

        return DB::table('product_variants as pv')
            ->leftJoin('variant_prices as vp', function ($join) {
                $join->on('vp.product_variant_id', '=', 'pv.id')->whereNull('vp.deleted_at');
            })
            ->leftJoin('offer_products as op', fn ($join) => $join->where('op.id', '=', $activeOfferProduct))
            ->whereColumn('pv.product_id', 'products.id')
            ->whereNull('pv.deleted_at')
            ->where('pv.status', '1')
            ->selectRaw("CASE
                WHEN COALESCE(vp.max_retail_price, 0) <= 0 THEN NULL
                WHEN op.discount_amount > 0 AND op.discount_type = 'percentage' THEN vp.max_retail_price - (vp.max_retail_price * op.discount_amount / 100)
                WHEN op.discount_amount > 0 AND op.discount_type = 'fixed' THEN vp.max_retail_price - op.discount_amount
                WHEN op.discount_amount > 0 THEN vp.max_retail_price
                ELSE {$variantPrice}
            END")
            ->orderByDesc('pv.stock')
            ->orderByRaw("CASE WHEN {$variantPrice} > 0 THEN 0 ELSE 1 END")
            ->orderByRaw($variantPrice)
            ->orderBy('pv.id')
            ->limit(1);
    }

    /**
     * A request price as a number literal. Comparing a sub-query with a bound value is a
     * text comparison on SQLite; the clamp keeps huge input such as 1e999 valid SQL.
     */
    public static function literal(int|float|string $price): Expression
    {
        return DB::raw(sprintf('%.2F', max(-self::MAX_PRICE, min(self::MAX_PRICE, (float) $price))));
    }
}
