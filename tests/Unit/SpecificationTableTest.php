<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Product\ProductSpecification;
use App\Models\Product\SpecificationGroup;
use App\Support\SpecificationTable;
use Illuminate\Support\Collection;
use Tests\TestCase;

class SpecificationTableTest extends TestCase
{
    public function test_prices_typed_as_a_specification_are_left_out(): void
    {
        $table = SpecificationTable::fromItems($this->items([
            ['General', 'Price', '2,350৳'],
            ['General', 'Regular Price', '2,790৳'],
            ['General', 'Product Price:', '৳'],
            ['General', 'Official Price', 'BDT. 1,599.00'],
            ['General', 'unofficial price ', 'BDT. 1,499.00'],
            ['General', 'Expected price', 'Coming soon'],
            ['General', 'Global price', '$1,099'],
            ['Battery', 'Capacity', '1000 mAh'],
        ]));

        $this->assertSame(['General', 'Battery'], array_column($table, 'name'));
        $this->assertSame(['Expected price', 'Global price'], $table[0]['group_values']->pluck('name')->all());
        $this->assertSame('1000 mAh', $table[1]['group_values'][0]['details']);
    }

    public function test_a_group_with_only_prices_is_not_shown(): void
    {
        $this->assertSame([], SpecificationTable::fromItems($this->items([['General', 'Price', '2,350৳']])));
    }

    /**
     * @param  list<array{string, string, string}>  $rows
     * @return Collection<int, ProductSpecification>
     */
    private function items(array $rows): Collection
    {
        $groupIds = ['General' => 1, 'Battery' => 2];

        return collect($rows)->map(fn (array $row, int $index): ProductSpecification => (new ProductSpecification)
            ->forceFill(['id' => $index + 1, 'details' => $row[2]])
            ->setRelation('parent', (new SpecificationGroup)->forceFill(['id' => $groupIds[$row[0]], 'name' => $row[0]]))
            ->setRelation('sub', (new SpecificationGroup)->forceFill(['id' => $index + 10, 'name' => $row[1]])));
    }
}
