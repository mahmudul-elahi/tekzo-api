<?php

namespace App\Services\Search;

use App\Models\Product\Product;
use App\Repositories\Product\ProductRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ProductSearchService
{
    private const int MIN_QUERY_LENGTH = 2;

    public function __construct(private readonly ProductRepository $products) {}

    /**
     * Search-as-you-type suggestions, or null when the query is too short.
     *
     * @return Collection<int, Product>|null
     */
    public function suggestions(string $query): ?Collection
    {
        $query = trim(mb_scrub($query, 'UTF-8'));

        if (strlen($query) < self::MIN_QUERY_LENGTH) {
            return null;
        }

        return $this->products->searchSuggestions($query);
    }

    /**
     * Paginated search results, or null when the query is too short.
     *
     * @param  array{brand: mixed, category: mixed, stock: mixed, min_price: mixed, max_price: mixed, sort_by: mixed}  $filters
     */
    public function results(string $query, array $filters, int $perPage): ?LengthAwarePaginator
    {
        $query = trim(mb_scrub($query, 'UTF-8'));

        if (strlen($query) < self::MIN_QUERY_LENGTH) {
            return null;
        }

        return $this->products->paginateSearch($query, $filters, $perPage);
    }
}
