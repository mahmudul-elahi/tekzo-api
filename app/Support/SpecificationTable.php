<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Product\ProductSpecification;
use Illuminate\Support\Collection;

/**
 * The specification table of a product page, its rows under their group names.
 */
class SpecificationTable
{
    /**
     * Prices staff typed as a specification. They stay as they are when the real price
     * changes, so the page would show two different prices.
     *
     * @var list<string>
     */
    private const array TYPED_PRICES = ['price', 'regular price', 'product price', 'official price', 'unofficial price'];

    /**
     * @param  Collection<int, ProductSpecification>  $items
     * @return list<array{id: ?int, name: ?string, group_values: Collection<int, array{id: int, name: ?string, details: ?string}>}>
     */
    public static function fromItems(Collection $items): array
    {
        return $items
            ->reject(fn (ProductSpecification $item): bool => self::isTypedPrice($item->sub?->name))
            ->groupBy(fn (ProductSpecification $item) => $item->parent?->id)
            ->map(function (Collection $rows): array {
                $group = $rows->first()->parent;

                return [
                    'id' => $group?->id,
                    'name' => $group?->name,
                    'group_values' => $rows->map(fn (ProductSpecification $item): array => [
                        'id' => $item->id,
                        'name' => $item->sub?->name,
                        'details' => $item->details,
                    ])->values(),
                ];
            })
            ->values()
            ->all();
    }

    private static function isTypedPrice(?string $name): bool
    {
        return in_array(strtolower(trim((string) $name, " :\t\n")), self::TYPED_PRICES, true);
    }
}
