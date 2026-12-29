<?php

namespace App\Services\PreOwned;

use App\Models\Brand\Brand;
use App\Models\PreOwned\PreOwned;
use App\Models\PreOwned\PreOwnedProductSeo;
use App\Repositories\Brand\BrandRepository;
use App\Repositories\PreOwned\PreOwnedRepository;
use App\Repositories\Product\ProductRepository;
use App\Support\ProductSeoText;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

class PreOwnedService
{
    private const int RECENTLY_SOLD_COUNT = 4;

    public function __construct(
        private readonly ProductRepository $products,
        private readonly PreOwnedRepository $preOwneds,
        private readonly BrandRepository $brands,
    ) {}

    /**
     * @param  array{brand: ?string, category: ?string, search: ?string, stock: mixed, min_price: mixed, max_price: mixed, sort_by: mixed}  $filters
     */
    public function paginateModels(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->products->paginateWithPreOwnedUnits($filters, $perPage);
    }

    /**
     * A product's pre-owned units plus its first unit (for brand and SEO), or null when it has none.
     *
     * Without a stock filter only units on sale are listed, and the last sold ones come apart
     * from them. When all are sold they are the list, so the page stays open. "all" lists both.
     *
     * @param  array{condition: mixed, storage: mixed, stock: mixed, min_price: mixed, max_price: mixed, sort_by: mixed}  $filters
     * @return array{first: PreOwned, units: LengthAwarePaginator, recentlySold: Collection<int, PreOwned>, availableCount: int, soldCount: int, lowestPrice: ?float}|null
     */
    public function unitsOfProduct(string $productSlug, array $filters, int $perPage): ?array
    {
        $first = $this->preOwneds->findFirstOfProductWithBrand($productSlug);

        if (! $first instanceof PreOwned) {
            return null;
        }

        [$sold, $available] = $this->preOwneds->pricesOfProduct($first->product_id)->partition('is_sold', true);

        if (blank($filters['stock']) && $available->isNotEmpty()) {
            $filters['stock'] = 'in_stock';
        }

        return [
            'first' => $first,
            'units' => $this->preOwneds->paginateOfProduct($productSlug, $filters, $perPage),
            'recentlySold' => $available->isNotEmpty() && $sold->isNotEmpty()
                ? $this->preOwneds->recentlySoldOfProduct($first->product_id, self::RECENTLY_SOLD_COUNT)
                : new Collection,
            'availableCount' => $available->count(),
            'soldCount' => $sold->count(),
            'lowestPrice' => $available->map->finalPrice()->filter(fn (float $price): bool => $price > 0)->min(),
        ];
    }

    /**
     * Brands that actually have at least one available (not sold) pre-owned unit, for the
     * marketplace filter sidebar. Narrower than the general brand endpoints on purpose.
     *
     * @return Collection<int, Brand>
     */
    public function brandsWithAvailableUnits(): Collection
    {
        return $this->brands->withAvailablePreOwned();
    }

    /**
     * One "shelf" per product model, each with up to $perGroupLimit of its available units.
     *
     * Units for every product on the page are fetched in a single query and limited per
     * shelf in memory, since a limited eager load only limits the whole query, not per parent.
     *
     * @param  array<int, string>  $brandSlugs
     * @return array{products: LengthAwarePaginator, unitsByProduct: SupportCollection<int, SupportCollection<int, PreOwned>>}
     */
    public function shelves(array $brandSlugs, int $perGroupLimit, int $perPage): array
    {
        $products = $this->products->paginateWithAvailablePreOwned($brandSlugs, $perPage);
        $unitsByProduct = $this->preOwneds->availableUnitsGroupedByProduct($products->pluck('id'))
            ->map(fn ($units) => $units->take($perGroupLimit));

        return [
            'products' => $products,
            'unitsByProduct' => $unitsByProduct,
        ];
    }

    /**
     * SEO for a product's pre-owned listing page. The title and description come from live
     * data; the tags and long text from its PreOwnedProductSeo entry when present.
     *
     * @return array<string, mixed>
     */
    public function productListingSeo(PreOwned $first, ?float $lowestPrice): array
    {
        $seo = $this->preOwneds->findProductSeo($first->product_id);

        $base = [
            'title' => ProductSeoText::usedTitle($first->product->product_name, $lowestPrice),
            'description' => ProductSeoText::usedDescription($first->product->product_name, $lowestPrice),
            'canonical' => config('services.front_base_url').'/used-device/'.$first->product->slug,
            'ogImage' => $first?->thumbnail_image ?? null,
            'siteName' => config('app.name'),
        ];

        if (! $seo instanceof PreOwnedProductSeo) {
            return array_merge($base, [
                'tags' => '',
                'longDescription' => '',
            ]);
        }

        return array_merge($base, [
            'tags' => $seo->tags,
            'long_description' => $seo->long_description,
        ]);
    }
}
