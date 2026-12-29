<?php

namespace App\Repositories\Product;

use App\Enums\ProductStatus;
use App\Models\PreOwned\PreOwned;
use App\Models\Product\Product;
use App\Models\Product\ProductVariant;
use App\Repositories\BaseRepository;
use App\Support\Filters\Product\ProductDisplayPrice;
use App\Support\Filters\Product\ProductFilter;
use App\Support\ProductSearchText;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Meilisearch\Exceptions\ApiException;
use Meilisearch\Exceptions\ExceptionInterface as MeilisearchException;

class ProductRepository extends BaseRepository
{
    /**
     * Meilisearch returns at most this many matches (its default maxTotalHits).
     */
    private const int MAX_SEARCH_MATCHES = 1000;

    private const int MAX_SUGGESTIONS = 20;

    private const int MIN_INDEX_SEARCH_LENGTH = 2;

    private const int MAX_PARTIAL_MATCHES = 48;

    /**
     * How long a product counts as a new arrival, also on its badge.
     */
    public const int NEW_ARRIVAL_DAYS = 30;

    /**
     * Index attributes that say what a product is, unlike its headline and description.
     */
    private const array PRODUCT_ATTRIBUTES = ['keywords', 'name', 'name_words', 'joined_words', 'joined_models', 'category', 'brand'];

    /**
     * Categories listed before accessories when a search names only a phone brand or type.
     */
    private const array PHONE_CATEGORIES = ['Smart Phones', 'Galaxy', 'iPhone', 'Pixel'];

    /**
     * Words in some phone names ("Moto G Power") that customers type for other products.
     */
    private const array NOT_PHONE_SEARCHES = ['power', 'air'];

    public function __construct(Product $product)
    {
        $this->model = $product;
    }

    public function findById(mixed $id): ?Product
    {
        return Product::find($id);
    }

    /**
     * Products with brand and category, keyed by id.
     *
     * @param  array<int, mixed>  $ids
     * @return Collection<int, Product>
     */
    public function withBrandAndCategoryKeyedById(array $ids): Collection
    {
        return Product::with(['brand', 'category'])
            ->withoutGlobalScope('isEcommerce')
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');
    }

    /**
     * A visible (active or coming soon) product with everything the detail page needs.
     */
    public function findVisibleBySlugForDetail(string $slug): ?Product
    {
        return $this->query()
            ->whereSlug($slug)
            ->whereIn('status', [ProductStatus::Active->value, ProductStatus::Comming->value])
            ->whereHas('brand', function ($query) {
                $query->where('status', true);
            })
            ->with([
                'category:id,parent_id,name,slug',
                'brand:id,name,slug,primary_logo,secondary_logo,shop_banner',
                'specificationItems.parent',
                'specificationItems.sub',
                'cares.care',
                'variants' => function ($q) {
                    $q->where('status', '1')
                        ->orderByLowestPrice()
                        ->with([
                            'attributeValues' => function ($q) {
                                $q->orderByRaw("(
                                        SELECT CASE WHEN LOWER(a.name) = 'color' THEN 0 ELSE 1 END
                                        FROM attributes a WHERE a.id = attribute_values.attribute_id LIMIT 1
                                    )");
                            },
                            'offerProduct',
                            'price',
                        ]);
                },
                'images',
                'videos' => function ($q) {
                    $q->whereNull('attribute_value_id');
                },
                'giftProduct' => function ($q) {
                    $q->where('is_active', ProductStatus::Active->value)
                        ->select(['id', 'product_id'])
                        ->with(['variants' => function ($q) {
                            $q->select(['id', 'product_id', 'gift_product_id', 'qty'])
                                ->with('product:id,product_name,slug,product_image');
                        }]);
                },

            ])
            ->withCount('productViews as view_count')
            ->withCount('reviews')
            ->withAvg('reviews', 'rating')
            ->first();
    }

    public function findIdBySlug(string $slug): ?Product
    {
        return $this->query()
            ->select('id')
            ->whereSlug($slug)
            ->first();
    }

    /**
     * A product that has no page of its own any more: switched off for online sale, inactive or deleted.
     */
    public function findRetiredBySlug(string $slug): ?Product
    {
        return $this->query()
            ->withoutGlobalScopes(Product::AVAILABILITY_SCOPES)
            ->select(['id', 'slug', 'category_id', 'deleted_at'])
            ->whereSlug($slug)
            ->with('category:id,slug,status')
            ->withExists('preOwned')
            ->first();
    }

    public function findCategorizedBySlug(string $slug): ?Product
    {
        return $this->query()
            ->whereNotNull('category_id')
            ->whereSlug($slug)
            ->first();
    }

    /**
     * Random sellable products from the same category as the given product.
     *
     * @return Collection<int, Product>
     */
    public function randomSellableInCategory(Product $product, int $limit): Collection
    {
        return $this->applySellableConstraints(
            $this->query()
                ->with($this->cardRelations())
                ->where('category_id', $product->category_id)
                ->where('id', '!=', $product->id)
        )
            ->withCount(['giftProduct', 'cares'])
            ->withAvg('reviews', 'rating')
            ->inRandomOrder()
            ->take($limit)
            ->get();
    }

    /**
     * Random sellable products from any category, skipping the given ids.
     *
     * @param  array<int, int>  $excludeIds
     * @return Collection<int, Product>
     */
    public function randomSellableExcept(array $excludeIds, int $limit): Collection
    {
        return $this->applySellableConstraints(
            $this->query()
                ->with($this->cardRelations())
                ->whereNotIn('id', $excludeIds)
        )
            ->withCount('giftProduct')
            ->withAvg('reviews', 'rating')
            ->inRandomOrder()
            ->take($limit)
            ->get();
    }

    /**
     * Visible products in the given categories, optionally narrowed to one brand, with listing filters applied.
     *
     * @param  array<int, int>  $categoryIds
     * @param  array{search: mixed, stock: mixed, min_price: mixed, max_price: mixed}  $filters
     */
    public function visibleInCategoriesQuery(array $categoryIds, ?string $brandSlug, array $filters): Builder
    {
        $query = $this->query()
            ->whereIn('category_id', $categoryIds)
            ->whereIn('status', [ProductStatus::Active->value, ProductStatus::Comming->value])
            ->whereHas('brand', function ($query) {
                $query->where('status', true);
            })
            ->when($brandSlug !== null, function ($query) use ($brandSlug) {
                $query->whereHas('brand', function ($q) use ($brandSlug) {
                    $q->where('slug', $brandSlug);
                });
            });

        (new ProductFilter($this->withSearchMatches($filters)))->apply($query);

        return $query;
    }

    /**
     * Paginate a category listing: coming soon first (unless sorted by price), in-stock next,
     * then by display price, numbering and id.
     */
    public function paginateCategoryListing(Builder $baseQuery, ?string $sortBy, int $perPage): LengthAwarePaginator
    {
        return (clone $baseQuery)
            ->addSelect($this->listingPriceSelects())
            ->when(! $this->isPriceSort($sortBy), fn (Builder $query) => $query->upcomingFirst())
            ->orderByRaw('has_stock DESC')
            ->orderByRaw('display_price IS NULL ASC')
            ->orderBy('display_price', $sortBy === 'price_asc' ? 'asc' : 'desc')
            ->orderBy('numbering', 'asc')
            ->orderBy('products.id', 'asc')
            // 'brand' is read per product by SingleCategoryProductResource —
            // without it, lazy-loading is blocked outside production (500).
            ->with(['offerProduct', 'brand', 'stockVariant' => function ($q) {
                $q->where('status', '1')
                    ->orderByLowestPrice()
                    ->with(['price']);
            }])
            ->withCount(['giftProduct', 'cares'])
            ->withAvg('reviews', 'rating')
            ->paginate($perPage);
    }

    /**
     * Paginate a brand's visible products: coming soon first (unless sorted by price), in-stock next,
     * then by display price, numbering and id.
     *
     * @param  array{search: mixed, stock: mixed, min_price: mixed, max_price: mixed}  $filters
     */
    public function paginateBrandListing(int $brandId, array $filters, ?string $categorySlug, ?string $sortBy, int $perPage): LengthAwarePaginator
    {
        return $this->query()
            ->select('products.*')
            ->where('brand_id', $brandId)
            ->tap(function ($query) use ($filters) {
                (new ProductFilter($this->withSearchMatches($filters)))->apply($query);
            })
            ->addSelect($this->listingPriceSelects())
            ->whereHas('brand', function ($query) {
                $query->where('status', true);
            })
            ->with('category:id,name,slug')
            ->whereIn('products.status', [ProductStatus::Active->value, ProductStatus::Comming->value])
            ->when(! $this->isPriceSort($sortBy), fn (Builder $query) => $query->upcomingFirst())
            ->orderByRaw('has_stock DESC')
            ->orderByRaw('display_price IS NULL ASC')
            ->orderBy('display_price', $sortBy === 'price_asc' ? 'asc' : 'desc')
            ->orderBy('numbering', 'asc')
            ->orderBy('products.id', 'asc')
            ->with([
                'offerProduct',
                'stockVariant' => function ($q) {
                    $q->where('status', '1')
                        ->orderByLowestPrice()
                        ->with(['price']);
                },
            ])
            ->withCount(['giftProduct', 'cares'])
            ->withAvg('reviews', 'rating')
            ->when($categorySlug !== null, function ($query) use ($categorySlug) {
                $query->whereHas('category', function ($q) use ($categorySlug) {
                    $q->where('slug', $categorySlug);
                });
            })
            ->paginate($perPage);
    }

    /**
     * The first 4 active products (home "flash sale products" block).
     *
     * @return Collection<int, Product>
     */
    public function firstActiveForFlashSaleBlock(): Collection
    {
        return $this->query()
            ->select('id', 'product_name', 'slug', 'headline', 'product_image', 'category_id', 'is_refurbished', 'status', 'a_status')
            ->where('status', ProductStatus::Active->value)

            ->with(['category:id,name,slug', 'stockVariant.price', 'offerProduct'])
            ->withCount('reviews')
            ->limit(4)
            ->get();
    }

    /**
     * Active products in any of the offers, in-stock first, then by price when a price sort is
     * given, then by numbering.
     *
     * @param  array<int, int>  $offerIds
     * @param  array{search: mixed, brand: mixed, category: mixed, stock: mixed, min_price: mixed, max_price: mixed, sort_by: mixed}  $filters
     * @return Collection<int, Product>
     */
    public function activeInOffers(array $offerIds, array $filters): Collection
    {
        return $this->query()
            ->select('products.*')
            ->whereHas('offerProduct', function ($query) use ($offerIds) {
                $query->whereIn('offer_id', $offerIds);
            })
            ->where('status', ProductStatus::Active->value)
            ->addSelect([
                'has_stock' => ProductVariant::selectRaw('MAX(stock)')
                    ->whereColumn('product_id', 'products.id')
                    ->where('status', '1')
                    ->limit(1),
            ])
            ->with(['category:id,name,slug', 'brand:id,name,slug,primary_logo', 'offerProduct' => function ($query) use ($offerIds) {
                $query->whereIn('offer_id', $offerIds);
            }, 'stockVariant' => function ($q) {
                $q->where('status', '1')
                    ->orderByLowestPrice()
                    ->with(['price']);
            }])

            ->withCount(['offerProduct', 'cares'])
            ->withAvg('reviews', 'rating')
            ->when(! $this->isPriceSort($filters['sort_by'] ?? null), fn (Builder $query) => $query->upcomingFirst())
            ->orderByRaw('has_stock DESC')
            ->tap(function ($query) use ($filters, $offerIds) {
                (new ProductFilter($this->withSearchMatches($filters), $offerIds))->apply($query);
            })
            ->orderBy('numbering', 'asc')
            ->orderBy('products.id', 'asc')
            ->get();
    }

    /**
     * Up to 8 active featured products from active brands that have a stock variant.
     *
     * @return Collection<int, Product>
     */
    public function featured(): Collection
    {
        return $this->query()
            ->select('id', 'slug', 'product_name', 'headline', 'product_image', 'category_id', 'has_official_warranty', 'is_chinese', 'is_unofficial', 'is_refurbished', 'purchase_point', 'booking_amount', 'status', 'a_status')
            ->where('status', ProductStatus::Active->value)
            ->where('a_status', ProductStatus::Featured->value)
            ->whereHas('brand', function ($query) {
                $query->where('status', true);
            })
            ->whereHas('stockVariant')
            ->with(['category:id,name,slug', 'offerProduct', 'stockVariant' => function ($q) {
                $q->where('status', '1')
                    ->orderByLowestPrice()
                    ->with(['price']);
            }])
            ->withCount(['giftProduct', 'cares'])
            ->withAvg('reviews', 'rating')
            ->limit(8)
            ->get();
    }

    /**
     * The 4 newest arrivals (created in the last 30 days).
     *
     * @return Collection<int, Product>
     */
    public function latestArrivals(): Collection
    {
        return $this->newArrivalsQuery(['id', 'slug', 'product_name', 'headline', 'product_image', 'category_id', 'has_official_warranty', 'is_chinese', 'is_unofficial', 'is_refurbished', 'purchase_point', 'booking_amount', 'status', 'a_status'])
            ->limit(4)
            ->get();
    }

    /**
     * Paginated arrivals created in the last 30 days, newest first. With a price sort:
     * in stock first, then by price, like the shop listing.
     *
     * @param  array{search: mixed, brand: mixed, category: mixed, stock: mixed, min_price: mixed, max_price: mixed, sort_by: mixed}  $filters
     */
    public function paginateNewArrivals(array $filters, int $perPage): LengthAwarePaginator
    {
        $query = $this->newArrivalsQuery([
            'id',
            'slug',
            'product_image',
            'product_name',
            'category_id',
            'brand_id',
            'status',
            'a_status',
            'headline',
            'created_at',
            'has_official_warranty',
            'is_chinese',
            'is_unofficial',
            'is_refurbished',
            'purchase_point',
            'booking_amount',
        ])->with('brand:id,name,slug');

        if (in_array($filters['sort_by'], ['price_asc', 'price_desc'], true)) {
            $query->reorder()
                ->addSelect([
                    'has_stock' => ProductVariant::selectRaw('CASE WHEN MAX(stock) > 0 THEN 1 ELSE 0 END')
                        ->whereColumn('product_id', 'products.id')
                        ->where('status', '1'),
                ])
                ->orderByRaw('has_stock DESC');
        }

        (new ProductFilter($this->withSearchMatches($filters)))->apply($query);

        return $query->orderByDesc('products.id')->paginate($perPage);
    }

    /**
     * Up to 20 search-as-you-type matches from the search index.
     *
     * @return Collection<int, Product>
     */
    public function searchSuggestions(string $query): Collection
    {
        // Twice as many as shown, as products hidden from the shop are dropped below
        $ids = $this->searchIds($query, self::MAX_SUGGESTIONS * 2);
        $positions = $ids->flip();

        return Product::query()
            ->whereIntegerInRaw('products.id', $ids)
            ->whereIn('products.status', [ProductStatus::Active->value, ProductStatus::Comming->value])
            ->whereHas('brand', function ($q) {
                $q->where('status', true);
            })
            ->with([
                'category:id,name,slug',
                'offerProduct',
                'stockVariant' => function ($q) {
                    $q->where('status', '1')
                        ->with('price')
                        ->orderByLowestPrice();
                },
                'brand:id,name,slug,primary_logo',
            ])
            ->withCount('cares')
            ->get()
            ->sortBy(fn (Product $product): int => $positions[$product->id])
            ->take(self::MAX_SUGGESTIONS)
            ->values();
    }

    /**
     * Ids of the index matches, most relevant first: phones for "samsung" or "mobile", then
     * products whose name, category or brand matches, then those only described that way.
     *
     * @return SupportCollection<int, int>
     */
    private function searchIds(string $query, int $limit): SupportCollection
    {
        $usedQuery = ProductSearchText::usedDeviceQuery($query);

        if ($usedQuery !== null) {
            $used = $this->usedDeviceIds($usedQuery, $limit);

            if ($used->isNotEmpty()) {
                return $used;
            }

            $query = $usedQuery === '' ? $query : $usedQuery;
        }

        $products = $this->productMatchIds($query, $limit);

        if ($products->isEmpty()) {
            return $this->descriptionOrPartialMatchIds($query, $limit);
        }

        return $this->uniqueIds($products->concat($this->fullMatchIds($query, $limit)), $limit);
    }

    /**
     * Add the search index matches to a listing's filters, so its search box understands the
     * same spellings and typos as the main search. Descriptions count only when no name, category
     * or brand matches, as listings have their own order and a passing mention would rank with
     * real matches. When the index is down or older than this code, the listing still searches
     * product names.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function withSearchMatches(array $filters): array
    {
        $search = $filters['search'] ?? null;

        if (! is_string($search) || mb_strlen(trim($search)) < self::MIN_INDEX_SEARCH_LENGTH) {
            return $filters;
        }

        try {
            $ids = $this->productMatchIds($search, self::MAX_SEARCH_MATCHES);

            if ($ids->isEmpty()) {
                $ids = $this->descriptionOrPartialMatchIds($search, self::MAX_SEARCH_MATCHES);
            }
        } catch (MeilisearchException $e) {
            report($e);

            return $filters;
        }

        return [...$filters, 'search_ids' => $ids->all()];
    }

    /**
     * Products sold online that have an unsold used unit and match the rest of the search,
     * most relevant first; all of them, newest first, when nothing else was typed.
     *
     * @return SupportCollection<int, int>
     */
    private function usedDeviceIds(string $query, int $limit): SupportCollection
    {
        $ids = $this->query()
            ->whereHas('preOwned', fn (Builder $unit) => $unit->where('is_sold', false))
            ->orderByDesc('id')
            ->pluck('id');

        if ($query !== '' && $ids->isNotEmpty()) {
            $ids = $this->productMatchIds($query, self::MAX_SEARCH_MATCHES)->intersect($ids);
        }

        return $this->uniqueIds($ids, $limit);
    }

    /**
     * Products with every word in their name, category or brand, phones first.
     *
     * @return SupportCollection<int, int>
     */
    private function productMatchIds(string $query, int $limit): SupportCollection
    {
        foreach (ProductSearchText::readings($query) as $reading) {
            $matches = $this->indexIds($reading, $limit, ['matchingStrategy' => 'all', 'attributesToSearchOn' => self::PRODUCT_ATTRIBUTES]);

            if ($matches->isNotEmpty()) {
                return $this->uniqueIds($this->phoneIds($reading, $limit)->concat($matches), $limit);
            }
        }

        return collect();
    }

    /**
     * Products described with every word or, when there are none, the closest that miss some.
     *
     * @return SupportCollection<int, int>
     */
    private function descriptionOrPartialMatchIds(string $query, int $limit): SupportCollection
    {
        $matches = $this->fullMatchIds($query, $limit);

        if ($matches->isEmpty()) {
            $matches = $this->indexIds(ProductSearchText::normalize($query), min($limit, self::MAX_PARTIAL_MATCHES), ['matchingStrategy' => 'last']);
        }

        return $this->uniqueIds($matches, $limit);
    }

    /**
     * Products with every word anywhere, descriptions included, in the first reading of the
     * query that finds any.
     *
     * @return SupportCollection<int, mixed>
     */
    private function fullMatchIds(string $query, int $limit): SupportCollection
    {
        foreach (ProductSearchText::readings($query) as $reading) {
            $matches = $this->indexIds($reading, $limit, ['matchingStrategy' => 'all']);

            if ($matches->isNotEmpty()) {
                return $matches;
            }
        }

        return collect();
    }

    /**
     * @param  SupportCollection<int, mixed>  $ids
     * @return SupportCollection<int, int>
     */
    private function uniqueIds(SupportCollection $ids, int $limit): SupportCollection
    {
        return $ids->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->take($limit)
            ->values();
    }

    /**
     * @param  array<string, mixed>  $searchOptions
     * @return SupportCollection<int, mixed>
     */
    private function indexIds(string $query, int $limit, array $searchOptions): SupportCollection
    {
        return Product::search($query, function ($meilisearch, string $query, array $options) use ($searchOptions) {
            return $meilisearch->search($query, [...$options, ...$searchOptions, 'attributesToRetrieve' => ['id']]);
        })
            ->whereIn('status', [ProductStatus::Active->value, ProductStatus::Comming->value])
            ->take($limit)
            ->keys();
    }

    /**
     * New arrivals, other products in stock, coming soon, sold out. Needs the has_stock column.
     */
    private function orderByAvailability(Builder $query, bool $newArrivalsFirst): void
    {
        $upcoming = ProductStatus::Comming->value;

        $query->orderByRaw(
            'CASE WHEN products.a_status = ? OR products.status = ? THEN 2'
            .($newArrivalsFirst ? ' WHEN has_stock > 0 AND products.created_at >= ? THEN 0' : '')
            .' WHEN has_stock > 0 THEN 1 ELSE 3 END',
            $newArrivalsFirst ? [$upcoming, $upcoming, now()->subDays(self::NEW_ARRIVAL_DAYS)] : [$upcoming, $upcoming],
        );
    }

    /**
     * Order by position in the given ids; products not among them come last.
     *
     * @param  array<int, int>  $ids
     */
    private function orderByRelevance(Builder $query, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $positions = collect($ids)->map(fn (int $id, int $position): string => "WHEN {$id} THEN {$position}")->implode(' ');
        $query->orderByRaw("CASE products.id {$positions} ELSE ".count($ids).' END');
    }

    /**
     * Phones with every word of the query in their name, brand or category. Best match
     * first, then newest. Empty for "samsung charger", as no phone matches both words.
     *
     * @return SupportCollection<int, mixed>
     */
    private function phoneIds(string $query, int $limit): SupportCollection
    {
        if (in_array(mb_strtolower(trim($query)), self::NOT_PHONE_SEARCHES, true)) {
            return collect();
        }

        try {
            return Product::search($query, function ($meilisearch, string $query, array $options) {
                $options['attributesToRetrieve'] = ['id'];
                $options['attributesToSearchOn'] = self::PRODUCT_ATTRIBUTES;
                $options['matchingStrategy'] = 'all';
                $options['filter'] = [
                    'category IN '.json_encode(self::PHONE_CATEGORIES),
                    'status IN ['.ProductStatus::Active->value.', '.ProductStatus::Comming->value.']',
                ];
                $options['sort'] = ['id:desc'];

                return $meilisearch->search($query, $options);
            })->take($limit)->keys();
        } catch (ApiException $e) {
            // The index settings are older than this code (run app:meilisearch): search still works
            report($e);

            return collect();
        }
    }

    /**
     * Paginated full search results: the search index decides what matches, then the shop
     * filters narrow it down before paging. Most relevant first; with a price sort, in
     * stock first and then by price, like the shop listing.
     *
     * @param  array{brand: mixed, category: mixed, stock: mixed, min_price: mixed, max_price: mixed, sort_by: mixed}  $filters
     */
    public function paginateSearch(string $query, array $filters, int $perPage): LengthAwarePaginator
    {
        $ids = $this->searchIds($query, self::MAX_SEARCH_MATCHES);

        $isPriceSort = in_array($filters['sort_by'], ['price_asc', 'price_desc'], true);

        $products = $this->query()
            ->select('products.*')
            ->whereIntegerInRaw('products.id', $ids)
            ->whereIn('products.status', [ProductStatus::Active->value, ProductStatus::Comming->value])
            ->whereHas('brand', function ($q) {
                $q->where('status', true);
            })
            ->with([
                'category:id,name,slug',
                'brand:id,name,slug',
                'offerProduct',
                'stockVariant' => function ($q) {
                    $q->where('status', '1')
                        ->orderByLowestPrice()
                        ->with(['price']);
                },
            ])
            ->withCount(['reviews', 'cares'])
            ->when($isPriceSort, function ($q) {
                $q->addSelect([
                    'has_stock' => ProductVariant::selectRaw('CASE WHEN MAX(stock) > 0 THEN 1 ELSE 0 END')
                        ->whereColumn('product_id', 'products.id')
                        ->where('status', '1'),
                ])->orderByRaw('has_stock DESC');
            });

        (new ProductFilter($filters))->apply($products);

        if (! $isPriceSort) {
            $this->orderByRelevance($products, $ids->all());
        }

        return $products->orderBy('products.id')->paginate($perPage);
    }

    /**
     * The shop listing: visible products from active brands. New arrivals come first, then the
     * other products in stock, coming soon products and sold out ones. A search keeps its relevance
     * order instead of starting with new arrivals. With a price sort, products in stock come first,
     * then the filter's price ordering, and the id is the final tiebreaker.
     *
     * @param  array{search: mixed, brand: mixed, category: mixed, stock: mixed, min_price: mixed, max_price: mixed, sort_by: mixed}  $filters
     */
    public function paginateShop(array $filters, int $perPage, mixed $page): LengthAwarePaginator
    {
        $isPriceSort = in_array($filters['sort_by'], ['price_asc', 'price_desc']);

        $filters = $this->withSearchMatches($filters);

        $query = $this->query()
            ->select(
                'id',
                'slug',
                'product_image',
                'product_name',
                'category_id',
                'brand_id',
                'status',
                'a_status',
                'headline',
                'created_at',
                'numbering',
                'has_official_warranty',
                'is_chinese',
                'is_unofficial',
                'is_refurbished',
                'purchase_point',
                'booking_amount'

            )
            ->whereHas('brand', function ($query) {
                $query->where('status', true);
            })
            ->addSelect([
                'has_stock' => ProductVariant::selectRaw('MAX(stock)')
                    ->whereColumn('product_id', 'products.id')
                    ->where('status', '1')
                    ->limit(1),
            ])
            ->whereIn('products.status', [ProductStatus::Active->value, ProductStatus::Comming->value])
            ->when(! $isPriceSort, fn (Builder $query) => $this->orderByAvailability($query, newArrivalsFirst: blank($filters['search'])))
            ->when($isPriceSort, fn (Builder $query) => $query->orderByRaw('CASE WHEN has_stock > 0 THEN 0 ELSE 1 END ASC'))
            // A price sort's own ordering has to be the next criterion right after
            // stock — numbering/id here would otherwise decide almost every row before
            // price ever got a chance to (orderBy calls are additive, not replacing).
            ->when(! $isPriceSort, function ($query) use ($filters) {
                $this->orderByRelevance($query, $filters['search_ids'] ?? []);
                $query->orderBy('numbering', 'asc')->orderByDesc('id');
            })
            ->with([
                'category:id,name,slug',
                'brand:id,name,slug',
                'offerProduct',
                'stockVariant' => function ($query) {
                    $query->where('status', '1')
                        ->orderByLowestPrice()
                        ->with(['price']);
                },
            ])
            ->withCount(['offerProduct', 'cares'])
            ->withAvg('reviews', 'rating');

        (new ProductFilter($filters))->apply($query);

        if ($isPriceSort) {
            // Products can tie on price — without a unique final tiebreaker, ties have
            // no guaranteed order across separate paginated requests, which can
            // duplicate or skip a product between pages.
            $query->orderBy('products.id', 'asc');
        }

        return $query->paginate($perPage, ['products.*'], 'page', $page);
    }

    /**
     * Slug and updated_at of every visible product with a stock variant, newest first (sitemap).
     *
     * @return Collection<int, Product>
     */
    public function sitemapEntries(): Collection
    {
        return $this->query()
            ->whereIn('status', [ProductStatus::Active->value, ProductStatus::Comming->value])
            ->whereHas('brand', function ($query) {
                $query->where('status', true);
            })
            ->whereHas('stockVariant')
            ->select(['slug', 'updated_at'])
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Active refurbished products from active brands with a stock variant, in stock first.
     * Sorting follows the same rules as the shop listing.
     *
     * @param  array{search: mixed, brand: mixed, category: mixed, stock: mixed, min_price: mixed, max_price: mixed, sort_by: mixed}  $filters
     */
    public function paginateRefurbished(array $filters, int $perPage): LengthAwarePaginator
    {
        $isPriceSort = in_array($filters['sort_by'], ['price_asc', 'price_desc']);

        $filters = $this->withSearchMatches($filters);

        $query = $this->query()
            ->select('id', 'slug', 'product_name', 'headline', 'product_image', 'category_id', 'brand_id', 'has_official_warranty', 'is_chinese', 'is_unofficial', 'is_refurbished', 'purchase_point', 'booking_amount', 'status', 'a_status')
            ->where('status', ProductStatus::Active->value)
            ->where('is_refurbished', true)
            ->whereHas('brand', function ($query) {
                $query->where('status', true);
            })
            ->whereHas('stockVariant')
            ->with(['category:id,name,slug', 'brand:id,name,slug', 'offerProduct', 'stockVariant' => function ($q) {
                $q->where('status', '1')
                    ->orderByLowestPrice()
                    ->with(['price']);
            }])
            ->addSelect([
                'has_stock' => ProductVariant::selectRaw('MAX(stock)')
                    ->whereColumn('product_id', 'products.id')
                    ->where('status', '1')
                    ->limit(1),
            ])
            ->whereIn('products.status', [ProductStatus::Active->value, ProductStatus::Comming->value])
            ->when(! $isPriceSort, fn (Builder $query) => $query->upcomingFirst())
            ->orderByRaw('CASE WHEN has_stock > 0 THEN 0 ELSE 1 END ASC')
            ->when(! $isPriceSort, function ($query) use ($filters) {
                $this->orderByRelevance($query, $filters['search_ids'] ?? []);
                $query->orderBy('numbering', 'asc')->orderByDesc('id');
            })
            ->withCount(['giftProduct', 'cares'])
            ->withAvg('reviews', 'rating');

        (new ProductFilter($filters))->apply($query);

        if ($isPriceSort) {
            $query->orderBy('products.id', 'asc');
        }

        return $query->paginate($perPage);
    }

    /**
     * Distinct brand ids of active refurbished products from active brands.
     *
     * @return SupportCollection<int, int>
     */
    public function refurbishedBrandIds(): SupportCollection
    {
        return $this->query()
            ->select('brand_id')
            ->where('status', ProductStatus::Active->value)
            ->where('is_refurbished', true)
            ->whereHas('brand', function ($query) {
                $query->where('status', true);
            })
            ->distinct()
            ->pluck('brand_id');
    }

    /**
     * Active products in an offer, with only that offer's offerProduct loaded.
     */
    public function paginateActiveInOffer(int $offerId, int $perPage): LengthAwarePaginator
    {
        return $this->query()
            ->whereHas('offerProduct', function ($query) use ($offerId) {
                $query->where('offer_id', $offerId);
            })
            ->with([
                'brand:id,name,slug',
                'stockVariant' => function ($query) {
                    $query->where('status', '1')
                        ->orderByLowestPrice()
                        ->with('price');
                },
                'offerProduct' => function ($query) use ($offerId) {
                    $query->where('offer_id', $offerId);
                },
            ])
            ->withAvg('reviews', 'rating')
            ->withCount('cares')
            ->where('status', ProductStatus::Active->value)
            ->paginate($perPage);
    }

    /**
     * Products that have pre-owned units, one card per product, also when the new product is
     * switched off for online sale.
     *
     * The card shows the cheapest available unit, or the cheapest sold one when every unit
     * is sold. Stock, price and sorting all use that unit, so a product is either in stock
     * or out of stock. In stock first, except for "newest"; Apple next when no sort is given.
     *
     * @param  array{brand: ?string, category: ?string, search: ?string, stock: mixed, min_price: mixed, max_price: mixed, sort_by: mixed}  $filters
     */
    public function paginateWithPreOwnedUnits(array $filters, int $perPage): LengthAwarePaginator
    {
        $stock = $filters['stock'];
        $sortBy = $filters['sort_by'];
        $isPriceSort = in_array($sortBy, ['price_asc', 'price_desc'], true);

        $available = fn ($query) => $query->where('is_sold', false);
        $cardUnitFirst = fn ($query) => $query->orderBy('is_sold')->orderBy('price')->orderBy('id');
        $cardPrice = fn () => $cardUnitFirst(
            PreOwned::query()->select('price')->whereColumn('product_id', 'products.id')
        )->limit(1);

        return $this->query()
            ->withoutGlobalScope('isEcommerce')
            ->select(['id', 'product_name', 'slug', 'headline', 'category_id', 'brand_id'])
            ->tap(function ($query) use ($filters) {
                (new ProductFilter($this->withSearchMatches([
                    'brand' => $filters['brand'],
                    'category' => $filters['category'],
                    'search' => $filters['search'],
                ])))->apply($query);
            })
            ->whereHas('preOwned')
            ->when($stock === 'in_stock', fn ($query) => $query->whereHas('preOwned', $available))
            ->when($stock === 'out_of_stock', fn ($query) => $query->whereDoesntHave('preOwned', $available))
            ->when(is_numeric($filters['min_price']), fn ($query) => $query->where($cardPrice(), '>=', ProductDisplayPrice::literal($filters['min_price'])))
            ->when(is_numeric($filters['max_price']), fn ($query) => $query->where($cardPrice(), '<=', ProductDisplayPrice::literal($filters['max_price'])))
            ->withCount(['preOwned as total_pre_owned' => $available])
            ->withMax(['preOwned as available_max_price' => $available], 'price')
            ->withMax('preOwned', 'price')
            ->withMax('preOwned as units_updated_at', 'updated_at')
            ->withCasts(['units_updated_at' => 'datetime'])
            ->with(['preOwned' => $cardUnitFirst, 'category:id,name,slug', 'brand:id,name,slug'])
            ->when($sortBy !== 'newest', fn ($query) => $query->orderByRaw('CASE WHEN total_pre_owned > 0 THEN 0 ELSE 1 END'))
            ->when($isPriceSort, fn ($query) => $query->orderBy($cardPrice(), $sortBy === 'price_asc' ? 'asc' : 'desc')->orderBy('id'))
            ->when(! $sortBy, function ($query) {
                $query->orderByRaw("CASE WHEN (SELECT slug FROM brands WHERE brands.id = products.brand_id) = 'apple' THEN 0 ELSE 1 END ASC");
            })
            ->when(! $isPriceSort, fn ($query) => $query->orderByDesc('id'))
            ->paginate($perPage);
    }

    /**
     * Products with at least one unsold pre-owned unit (optionally from the given brands),
     * with that count, also when the new product is switched off for online sale. Apple first,
     * then newest.
     *
     * @param  array<int, string>  $brandSlugs
     */
    public function paginateWithAvailablePreOwned(array $brandSlugs, int $perPage): LengthAwarePaginator
    {
        return $this->query()
            ->withoutGlobalScope('isEcommerce')
            ->select(['id', 'product_name', 'slug', 'brand_id'])
            ->whereHas('preOwned', fn ($q) => $q->where('is_sold', '!=', true))
            ->when(count($brandSlugs) > 0, function ($query) use ($brandSlugs) {
                $query->whereHas('brand', fn ($q) => $q->whereIn('slug', $brandSlugs));
            })
            ->withCount(['preOwned as available_pre_owned_count' => fn ($q) => $q->where('is_sold', '!=', true)])
            ->orderByRaw("CASE WHEN (SELECT slug FROM brands WHERE brands.id = products.brand_id) = 'apple' THEN 0 ELSE 1 END ASC")
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Record a unique view; repeat views from the same visitor are ignored.
     */
    public function recordView(int $productId, string $visitorHash): void
    {
        DB::table('product_views')->insertOrIgnore([
            'product_id' => $productId,
            'visitor_hash' => $visitorHash,
            'viewed_at' => now(),
        ]);
    }

    /**
     * Active products from active brands, created in the last 30 days, with a stock variant; newest first.
     *
     * @param  array<int, string>  $columns  selected before the count/avg sub-selects are added
     */
    private function newArrivalsQuery(array $columns): Builder
    {
        return $this->query()
            ->select($columns)
            ->where('status', ProductStatus::Active->value)
            ->where('created_at', '>=', now()->subDays(self::NEW_ARRIVAL_DAYS))
            ->whereHas('brand', function ($query) {
                $query->where('status', true);
            })
            ->whereHas('stockVariant')
            ->with(['category:id,name,slug', 'offerProduct', 'stockVariant' => function ($q) {
                $q->where('status', '1')
                    ->orderByLowestPrice()
                    ->with(['price']);
            }])
            ->withCount(['giftProduct', 'cares'])
            ->withAvg('reviews', 'rating')
            ->upcomingFirst()
            ->orderByDesc('created_at');
    }

    private function isPriceSort(mixed $sortBy): bool
    {
        return in_array($sortBy, ['price_asc', 'price_desc'], true);
    }

    /**
     * Active product, active brand, and at least one in-stock active variant with a real price.
     */
    private function applySellableConstraints(Builder $query): Builder
    {
        return $query
            ->where('status', ProductStatus::Active)
            ->whereHas('brand', function ($query) {
                $query->where('status', true);
            })
            ->whereHas(
                'variants',
                fn ($q) => $q
                    ->where('stock', true)
                    ->where('status', '1')
                    ->whereHas('price', fn ($p) => $p->where('max_retail_price', '>', 0))
            );
    }

    /**
     * Relations a product card needs.
     *
     * @return array<int|string, mixed>
     */
    private function cardRelations(): array
    {
        return [
            'category:id,name,slug',
            'offerProduct',
            'stockVariant' => function ($q) {
                $q->where('status', '1')
                    ->where('stock', true)
                    ->orderByLowestPrice()
                    ->with(['price']);
            },
        ];
    }

    /**
     * Sub-selects used to sort listings.
     *
     * - has_stock: 1 when any active variant is in stock.
     * - display_price: the final_price the card shows; NULL (always sorted last) when the
     *   product has no real price.
     *
     * @return array<string, Builder|\Illuminate\Database\Query\Builder>
     */
    private function listingPriceSelects(): array
    {
        return [
            'has_stock' => ProductVariant::selectRaw('CASE WHEN MAX(stock) > 0 THEN 1 ELSE 0 END')
                ->whereColumn('product_id', 'products.id')
                ->where('status', '1')
                ->limit(1),
            'display_price' => ProductDisplayPrice::query(),
        ];
    }
}
