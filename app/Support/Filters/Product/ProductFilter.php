<?php

namespace App\Support\Filters\Product;

use Illuminate\Database\Eloquent\Builder;

class ProductFilter
{
    private const int SEARCH_MAX_LENGTH = 100;

    /**
     * Shorter words ("s 2") would match across unrelated words once spaces are ignored.
     */
    private const int MIN_JOINED_SEARCH_LENGTH = 4;

    /**
     * @param  array<string, mixed>  $filters  "search_ids" are products the search index found for "search"
     * @param  array<int, int>|null  $offerIds  price products by these offers only (flash sale)
     */
    public function __construct(protected array $filters, private readonly ?array $offerIds = null) {}

    public function apply(Builder $query): Builder
    {
        $this->applySearchFilter($query);
        $this->applyBrandFilter($query);
        $this->applyStockFilter($query);
        $this->applyPriceRangeFilter($query);
        $this->applyPriceSortFilter($query);
        $this->applyCategoryFilter($query);

        return $query;
    }

    //  BRAND FILTER
    private function applyBrandFilter(Builder $query): void
    {
        $brand = $this->filters['brand'] ?? null;

        if ($brand && $brand !== 'all') {
            $query->whereHas('brand', fn ($q) => $q->where('slug', $brand));
        }
    }

    private function applyCategoryFilter(Builder $query): void
    {
        $category = $this->filters['category'] ?? null;

        if ($category && $category !== 'all') {
            $query->whereHas('category', fn ($q) => $q->where('slug', $category));
        }
    }

    // STOCK FILTER
    private function applyStockFilter(Builder $query): void
    {
        $stockStatus = $this->filters['stock'] ?? null;

        if (! $stockStatus || $stockStatus === 'all') {
            return;
        }

        // Soft-deleted variants aren't excluded automatically here —
        // without this, a product whose only "stock=true" row is soft-deleted
        // incorrectly counts as in-stock even though nothing sellable is left.
        $activeVariant = fn ($q) => $q->where('status', '1')->whereNull('deleted_at');

        if ($stockStatus === 'in_stock') {
            $query->whereHas('variants', fn ($q) => $activeVariant($q)->where('stock', true));
        } elseif ($stockStatus === 'out_of_stock') {
            $query->where(function ($q) use ($activeVariant) {
                $q->whereDoesntHave('variants', $activeVariant)
                    ->orWhere(function ($q2) use ($activeVariant) {
                        $q2->whereHas('variants', $activeVariant)
                            ->whereDoesntHave('variants', fn ($q3) => $activeVariant($q3)->where('stock', true));
                    });
            });
        }
    }

    // MIN / MAX PRICE FILTER (on the price the card shows, not on any variant)
    private function applyPriceRangeFilter(Builder $query): void
    {
        $minPrice = $this->filters['min_price'] ?? null;
        $maxPrice = $this->filters['max_price'] ?? null;

        if (is_numeric($minPrice)) {
            $query->where(ProductDisplayPrice::query($this->offerIds), '>=', ProductDisplayPrice::literal($minPrice));
        }

        if (is_numeric($maxPrice)) {
            $query->where(ProductDisplayPrice::query($this->offerIds), '<=', ProductDisplayPrice::literal($maxPrice));
        }
    }

    // NAME SEARCH
    private function applySearchFilter(Builder $query): void
    {
        $search = $this->filters['search'] ?? null;

        if (! is_string($search) || trim($search) === '') {
            return;
        }

        $term = mb_strtolower(mb_substr(trim($search), 0, self::SEARCH_MAX_LENGTH));
        $joinedTerm = str_replace([' ', '-'], '', $term);

        $query->where(function (Builder $query) use ($term, $joinedTerm) {
            $query->whereRaw("LOWER(products.product_name) LIKE ? ESCAPE '!'", [$this->likePattern($term)])
                ->when(
                    mb_strlen($joinedTerm) >= self::MIN_JOINED_SEARCH_LENGTH,
                    fn (Builder $query) => $query->orWhereRaw(
                        "REPLACE(REPLACE(LOWER(products.product_name), ' ', ''), '-', '') LIKE ? ESCAPE '!'",
                        [$this->likePattern($joinedTerm)],
                    ),
                )
                ->when(
                    $this->filters['search_ids'] ?? [],
                    fn (Builder $query, array $ids) => $query->orWhereIntegerInRaw('products.id', $ids),
                );
        });
    }

    private function likePattern(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }

    //  PRICE SORT FILTER
    private function applyPriceSortFilter(Builder $query): void
    {
        $sortBy = $this->filters['sort_by'] ?? null;

        if (! in_array($sortBy, ['price_asc', 'price_desc'], true)) {
            return;
        }

        $query->addSelect(['display_price' => ProductDisplayPrice::query($this->offerIds)])
            ->orderByRaw('display_price IS NULL ASC')
            ->orderBy('display_price', $sortBy === 'price_asc' ? 'asc' : 'desc');
    }
}
