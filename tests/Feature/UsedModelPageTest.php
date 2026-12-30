<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The page of one used model: what is on sale comes first, and Google gets the live price.
 */
class UsedModelPageTest extends TestCase
{
    use CreatesPreOwnedSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createPreOwnedSchema();

        DB::table('brands')->insert(['id' => 1, 'name' => 'Apple', 'slug' => 'apple']);
        DB::table('products')->insert(['id' => 10, 'product_name' => 'iPhone 14', 'slug' => 'iphone-14', 'brand_id' => 1, 'is_ecommerce' => true]);
        DB::table('pre_owned_product_seos')->insert(['product_id' => 10, 'title' => 'Used iPhone 14 | TEKZO', 'description' => 'Old text', 'tags' => 'used', 'long_description' => 'Long text']);
    }

    public function test_only_units_on_sale_are_listed_and_counted(): void
    {
        $this->units([['is_sold' => true], ['is_sold' => false], ['is_sold' => true], ['is_sold' => false]]);

        $this->page()
            ->assertJsonPath('data.preOwneds.*.id', [2, 4])
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.pagination.last_page', 1)
            ->assertJsonPath('data.available_count', 2)
            ->assertJsonPath('data.sold_count', 2);
    }

    public function test_the_units_sold_last_come_apart_from_the_list(): void
    {
        $this->units([
            ['is_sold' => false],
            ...array_map(fn (int $day): array => ['is_sold' => true, 'updated_at' => "2026-12-0{$day} 10:00:00"], [5, 1, 4, 3, 2]),
        ]);

        $this->page()->assertJsonPath('data.recently_sold.*.id', [2, 4, 5, 6]);
    }

    public function test_sold_units_are_the_list_when_nothing_is_on_sale(): void
    {
        $this->units([['is_sold' => true, 'price' => 40000]]);

        $this->page()
            ->assertJsonPath('data.preOwneds.0.product_name', 'iPhone 14')
            ->assertJsonPath('data.recently_sold', [])
            ->assertJsonPath('data.lowest_price', null)
            ->assertJsonPath('data.seoData.title', 'Used iPhone 14 Price in Bangladesh')
            ->assertJsonPath('data.seoData.description', 'Used iPhone 14 price in Bangladesh. Sold out right now. See recently sold phones and similar used models at TEKZO.');
    }

    public function test_the_stock_filter_still_decides_when_it_is_given(): void
    {
        $this->units([['is_sold' => true], ['is_sold' => false]]);

        $this->page('stock=all')->assertJsonPath('data.preOwneds.*.id', [2, 1]);
        $this->page('stock=out_of_stock')->assertJsonPath('data.preOwneds.*.id', [1]);
    }

    public function test_a_page_that_no_longer_exists_shows_the_last_one(): void
    {
        $this->units(array_fill(0, 3, ['is_sold' => false]));

        $this->page('per_page=2&page=9')
            ->assertJsonPath('data.preOwneds.*.id', [3])
            ->assertJsonPath('data.pagination.current_page', 2);
    }

    public function test_the_search_text_has_the_lowest_price_a_customer_can_pay(): void
    {
        $this->units([
            ['is_sold' => true, 'price' => 10000],
            ['is_sold' => false, 'price' => 60000],
            ['is_sold' => false, 'price' => 65000, 'discount_type' => 'fixed', 'discount_amount' => 7500],
        ]);

        $this->page()
            ->assertJsonPath('data.lowest_price', 57500)
            ->assertJsonPath('data.seoData.title', 'Used iPhone 14 Price in Bangladesh | From ৳57,500')
            ->assertJsonPath('data.seoData.description', 'Buy a used iPhone 14 from ৳57,500. Check battery health and condition for each phone at TEKZO.')
            ->assertJsonPath('data.seoData.tags', 'used')
            ->assertJsonPath('data.seoData.long_description', 'Long text');
    }

    public function test_battery_health_never_has_a_percent_sign(): void
    {
        $this->units(array_map(fn (?string $health): array => ['is_sold' => false, 'battery_health' => $health], ['88%', '91', '87 %%', null]));

        $this->page()->assertJsonPath('data.preOwneds.*.battery_health', ['88', '91', '87', null]);
    }

    public function test_a_text_that_means_no_warranty_is_not_sent_as_one(): void
    {
        $texts = ['no', 'N/A', 'o', ' No warranty. ', '-', '', 'নেই', null, '6 months', 'No. 1 Care, 1 year', '৬ মাস'];

        $this->units(array_map(fn (?string $text): array => ['is_sold' => false, 'official_service_warranty' => $text], $texts));

        $this->page()->assertJsonPath('data.preOwneds.*.official_service_warranty', [
            ...array_fill(0, 8, null), '6 months', 'No. 1 Care, 1 year', '৬ মাস',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $units
     */
    private function units(array $units): void
    {
        foreach ($units as $unit) {
            DB::table('pre_owneds')->insert(['product_id' => 10, 'price' => 50000, ...$unit]);
        }
    }

    private function page(string $query = ''): TestResponse
    {
        return $this->getJson("/api/v1/pre-owneds/iphone-14/products?{$query}")->assertOk();
    }
}
