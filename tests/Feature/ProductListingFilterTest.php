<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Product\Product;
use App\Repositories\Coupon\CouponRepository;
use App\Repositories\Product\ProductRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Scout\Builder;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\Engine;
use Meilisearch\Endpoints\Indexes;
use Meilisearch\Exceptions\CommunicationException;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Listings must filter and sort on the final_price they return. They used to match any
 * variant, so a ৳0 placeholder variant let a ৳200,000 product through "max ৳50,000".
 */
class ProductListingFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(CouponRepository::class, function (MockInterface $mock) {
            $mock->shouldReceive('findBestPublicForProduct')->andReturnNull();
        });

        $this->createSchema();

        DB::table('brands')->insert([
            ['id' => 1, 'name' => 'Apple', 'slug' => 'apple', 'status' => 1],
            ['id' => 2, 'name' => 'Anker', 'slug' => 'anker', 'status' => 1],
        ]);
        DB::table('categories')->insert([
            ['id' => 1, 'name' => 'Computers', 'slug' => 'computers'],
            ['id' => 2, 'name' => 'Chargers', 'slug' => 'chargers'],
        ]);

        $this->product(1, 'iMac', brandId: 1, categoryId: 1, variants: [
            ['stock' => 1, 'price' => 200000],
            ['stock' => 0, 'price' => 0],
        ]);
        $this->product(2, 'Watch Ultra', brandId: 1, categoryId: 1, variants: [
            ['stock' => 1, 'price' => 100000, 'discount_fixed' => 2500],
        ]);
        $this->product(3, 'Charger 100% Pro', brandId: 2, categoryId: 2, variants: [
            ['stock' => 0, 'price' => 1000],
            ['stock' => 1, 'price' => 5000],
        ]);
        $this->product(4, 'Power Bank', brandId: 2, categoryId: 2, variants: [
            ['stock' => 1, 'price' => 4000],
        ]);
        $this->product(5, 'Old Cable', brandId: 2, categoryId: 2, variants: [
            ['stock' => 0, 'price' => 500],
        ]);
        $this->product(6, 'Unpriced Dock', brandId: 2, categoryId: 2, variants: [
            ['stock' => 0, 'price' => 0],
        ]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<int, int>  $expectedIds
     */
    #[DataProvider('listingQueries')]
    public function test_new_arrivals_apply_filters_and_sorting(array $query, array $expectedIds): void
    {
        $response = $this->getJson('/api/v1/new-arrival-products?'.http_build_query($query))->assertOk();

        $this->assertSame($expectedIds, $response->json('data.data.*.id'));
        $this->assertSame(count($expectedIds), $response->json('data.pagination.total'));
    }

    /**
     * @return array<string, array{array<string, mixed>, array<int, int>}>
     */
    public static function listingQueries(): array
    {
        return [
            'no filter, newest first' => [[], [6, 5, 4, 3, 2, 1]],
            'max price ignores 0-priced variants' => [['max_price' => 50000], [5, 4, 3]],
            'min price uses the discounted price' => [['min_price' => 98000], [1]],
            'range uses the in-stock variant price' => [['min_price' => 4500, 'max_price' => 6000], [3]],
            'in stock' => [['stock' => 'in_stock'], [4, 3, 2, 1]],
            'out of stock' => [['stock' => 'out_of_stock'], [6, 5]],
            'brand' => [['brand' => 'apple'], [2, 1]],
            'category' => [['category' => 'chargers', 'stock' => 'in_stock'], [4, 3]],
            'search is case-insensitive' => [['search' => 'PRO'], [3]],
            'search treats % literally' => [['search' => '%'], [3]],
            'cheapest first, sold out then unpriced last' => [['sort_by' => 'price_asc'], [4, 3, 2, 1, 5, 6]],
            'dearest first, sold out then unpriced last' => [['sort_by' => 'price_desc'], [1, 2, 3, 4, 5, 6]],
            'non-numeric price is ignored' => [['max_price' => 'abc', 'brand' => 'apple'], [2, 1]],
        ];
    }

    public function test_price_filter_uses_the_active_offer_discount(): void
    {
        DB::table('offers')->insert([
            'id' => 1, 'is_active' => 1, 'start_at' => now()->subDays(2), 'end_at' => now()->addDays(2),
        ]);
        DB::table('offer_products')->insert([
            'offer_id' => 1, 'product_id' => 1, 'discount_type' => 'percentage', 'discount_amount' => 80,
        ]);

        $response = $this->getJson('/api/v1/new-arrival-products?brand=apple&max_price=50000')->assertOk();

        $this->assertSame([1], $response->json('data.data.*.id'));
        $this->assertEquals(40000, $response->json('data.data.0.final_price'));
    }

    public function test_flash_sale_shows_the_products_of_every_offer_on_the_slider(): void
    {
        $this->sliderOffer(1, [2 => 50, 4 => 10], ['end_at' => now()->addDays(5)]);
        $this->sliderOffer(2, [3 => 20], ['end_at' => now()->addDays(3)]);
        $this->sliderOffer(3, [1 => 20], ['show_on_slider' => 0]);

        $response = $this->getJson('/api/v1/flash-sales')->assertOk();

        $this->assertSame([2, 3, 4], $response->json('data.products.*.id'));
        $this->assertEquals([50000, 4000, 3600], $response->json('data.products.*.final_price'));
        $this->assertSame(2, $response->json('data.offer.id'), 'the countdown uses the offer that ends first');
    }

    public function test_an_offer_comes_with_its_banner_for_phones(): void
    {
        $this->sliderOffer(1, [2 => 50], [
            'slug' => 'winter-sale', 'banner' => 'https://example.test/desktop.webp', 'mobile_banner' => 'https://example.test/phone.webp',
        ]);

        $this->getJson('/api/v1/offer/winter-sale/products')
            ->assertOk()
            ->assertJsonPath('offer.banner', 'https://example.test/desktop.webp')
            ->assertJsonPath('offer.mobile_banner', 'https://example.test/phone.webp');
        $this->getJson('/api/v1/flash-sales')
            ->assertOk()
            ->assertJsonPath('data.offer.mobile_banner', 'https://example.test/phone.webp');
    }

    public function test_flash_sale_filters_and_sorts_by_the_price_of_the_slider_offers(): void
    {
        $this->sliderOffer(1, [2 => 50, 4 => 10]);
        $this->sliderOffer(2, [3 => 20]);
        $this->sliderOffer(3, [4 => 90], ['show_on_slider' => 0]);

        $this->assertSame([4, 3], $this->getJson('/api/v1/flash-sales?sort_by=price_asc&max_price=4000')->assertOk()->json('data.products.*.id'));
    }

    /**
     * @param  array<string, mixed>  $offer
     */
    #[DataProvider('offersNotRunning')]
    public function test_flash_sale_skips_ticked_offers_that_are_not_running(array $offer): void
    {
        $this->sliderOffer(1, [2 => 50]);
        $this->sliderOffer(2, [3 => 20], $offer);

        $response = $this->getJson('/api/v1/flash-sales')->assertOk();

        $this->assertSame([2], $response->json('data.products.*.id'));
        $this->assertSame(1, $response->json('data.offer.id'));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function offersNotRunning(): array
    {
        return [
            'inactive' => [['is_active' => 0]],
            'ended' => [['end_at' => '2020-01-01 00:00:00']],
            'not started' => [['start_at' => '2099-01-01 00:00:00', 'end_at' => '2099-02-01 00:00:00']],
        ];
    }

    public function test_flash_sale_is_empty_when_no_offer_is_on_the_slider(): void
    {
        $this->sliderOffer(1, [2 => 50], ['show_on_slider' => 0]);

        $this->getJson('/api/v1/flash-sales')->assertOk()
            ->assertJsonPath('data.products', [])
            ->assertJsonPath('data.offer', null);
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<int, int>  $expectedIds
     */
    #[DataProvider('searchQueries')]
    public function test_search_filters_the_index_matches_before_paging(array $query, array $expectedIds, int $expectedTotal): void
    {
        $this->searchIndexReturns([3, 1, 5, 2, 999]);

        $response = $this->getJson('/api/v1/search?'.http_build_query(['query' => 'any', ...$query]))->assertOk();

        $this->assertSame($expectedIds, $response->json('data.data.*.id'));
        $this->assertSame($expectedTotal, $response->json('data.pagination.total'));
    }

    /**
     * @return array<string, array{array<string, mixed>, array<int, int>, int}>
     */
    public static function searchQueries(): array
    {
        return [
            'no filter keeps relevance order' => [[], [3, 1, 5, 2], 4],
            'second page continues the order' => [['per_page' => 3, 'page' => 2], [2], 4],
            'filtered total with paging' => [['brand' => 'apple', 'per_page' => 1], [1], 2],
            'filters combine' => [['brand' => 'apple', 'stock' => 'in_stock', 'max_price' => 100000], [2], 1],
            'out of stock' => [['stock' => 'out_of_stock'], [5], 1],
            'price sort puts sold out last' => [['sort_by' => 'price_asc'], [3, 2, 1, 5], 4],
            'unknown and empty values are ignored' => [['sort_by' => 'x', 'stock' => 'x', 'brand' => '', 'min_price' => 'x'], [3, 1, 5, 2], 4],
        ];
    }

    public function test_suggestions_keep_the_index_order_and_drop_hidden_products(): void
    {
        DB::table('products')->where('id', 1)->update(['status' => 0]);
        $this->searchIndexReturns([3, 1, 5, 2, 999]);

        $this->assertSame([3, 5, 2], $this->getJson('/api/v1/search-products?query=any')->assertSuccessful()->json('data.*.id'));
    }

    public function test_search_lists_matching_phones_before_other_matches(): void
    {
        $engine = Mockery::mock(Engine::class);
        $engine->shouldReceive('keys')->andReturn(collect([3, 1, 5, 2]), collect([2, 1]));
        app(EngineManager::class)->extend('fake', fn () => $engine);
        config(['scout.driver' => 'fake']);

        $this->assertSame([2, 1, 3, 5], $this->getJson('/api/v1/search-products?query=samsung')->assertSuccessful()->json('data.*.id'));
    }

    public function test_power_search_does_not_put_phones_first(): void
    {
        $this->searchIndexAnswers(fn (string $query, array $options): array => is_array($options['filter'] ?? null) ? [1] : [4, 1]);

        $this->assertSame([4, 1], $this->getJson('/api/v1/search-products?query=Power')->assertSuccessful()->json('data.*.id'));
    }

    public function test_search_lists_products_only_described_that_way_last(): void
    {
        $this->searchIndexAnswers(fn (string $query, array $options): array => match (true) {
            is_array($options['filter'] ?? null) => [],
            isset($options['attributesToSearchOn']) => [5, 2],
            default => [1, 2, 5],
        });

        $this->assertSame([5, 2, 1], $this->getJson('/api/v1/search-products?query=laptop')->assertSuccessful()->json('data.*.id'));
        $this->assertNotContains(1, $this->shopSearchIds('laptop'));
    }

    public function test_suggestions_send_only_the_brand_and_category_fields_shown(): void
    {
        $this->searchIndexReturns([1]);

        $product = $this->getJson('/api/v1/search-products?query=imac')->assertSuccessful()->json('data.0');

        $this->assertSame(['id', 'name', 'slug'], array_keys($product['category']));
        $this->assertSame(['id', 'name', 'slug', 'primary_logo'], array_keys($product['brand']));
    }

    public function test_a_search_for_used_lists_the_products_with_an_unsold_used_unit(): void
    {
        DB::table('pre_owneds')->insert([
            ['product_id' => 1, 'price' => 90000, 'is_sold' => false],
            ['product_id' => 2, 'price' => 50000, 'is_sold' => false],
            ['product_id' => 4, 'price' => 2000, 'is_sold' => true],
        ]);
        $this->searchIndexReturns([4, 3, 1]);

        $this->assertSame([2, 1], $this->getJson('/api/v1/search-products?query=used')->assertSuccessful()->json('data.*.id'));
        $this->assertSame([1], $this->getJson('/api/v1/search-products?query=used+computer')->assertSuccessful()->json('data.*.id'));
    }

    public function test_a_search_for_used_shows_the_new_products_when_no_used_unit_matches(): void
    {
        $this->searchIndexReturns([4, 3]);

        $this->assertSame([4, 3], $this->getJson('/api/v1/search-products?query=used+charger')->assertSuccessful()->json('data.*.id'));
    }

    public function test_search_without_matches_or_query_returns_no_products(): void
    {
        $this->searchIndexReturns([]);

        $this->getJson('/api/v1/search?query=nothing')->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->getJson('/api/v1/search?query=')->assertOk()->assertJsonPath('data.products', []);
    }

    public function test_suggestions_are_sent_with_a_status_the_website_does_not_keep(): void
    {
        $this->searchIndexReturns([1]);
        DB::table('products')->where('id', 1)->update(['status' => 0]);
        $this->getJson('/api/v1/search-products?query=imac')->assertStatus(203)->assertExactJson(['data' => []]);

        DB::table('products')->where('id', 1)->update(['status' => 1]);
        $this->getJson('/api/v1/search-products?query=imac')->assertStatus(203)->assertJsonPath('data.0.id', 1);
    }

    public function test_recently_saved_products_are_added_to_the_search_index(): void
    {
        DB::table('products')->update(['updated_at' => now()->subHour()]);
        DB::table('products')->whereIn('id', [2, 3, 4])->update(['updated_at' => now()->subMinute()]);
        DB::table('products')->where('id', 3)->update(['is_ecommerce' => false]);
        DB::table('products')->where('id', 4)->update(['deleted_at' => now()]);

        $indexed = [];
        $engine = Mockery::mock(Engine::class);
        $engine->shouldReceive('update')->andReturnUsing(function ($products) use (&$indexed): void {
            $indexed = [...$indexed, ...$products->map->toSearchableArray()];
        });
        app(EngineManager::class)->extend('fake', fn () => $engine);
        config(['scout.driver' => 'fake']);

        $this->artisan('app:index-changed-products')->assertSuccessful();

        $this->assertSame([2], array_column($indexed, 'id'));
        $this->assertSame('Apple', $indexed[0]['brand']);
    }

    #[DataProvider('joinedNameSearches')]
    public function test_listing_search_ignores_spaces_and_hyphens_in_names(string $search, array $expectedIds): void
    {
        $this->assertSame($expectedIds, $this->getJson('/api/v1/new-arrival-products?'.http_build_query(['search' => $search]))->assertOk()->json('data.data.*.id'));
    }

    /**
     * @return array<string, array{string, array<int, int>}>
     */
    public static function joinedNameSearches(): array
    {
        return [
            'two words typed as one' => ['powerbank', [4]],
            'hyphenated' => ['Watch-Ultra', [2]],
            'too short to join' => ['d-c', []],
        ];
    }

    public function test_shop_lists_new_arrivals_then_other_stock_then_coming_soon_then_sold_out(): void
    {
        // Numbers 1 to 4 are in stock, 5 and 6 are sold out.
        DB::table('products')->whereIn('id', [3, 4])->update(['created_at' => now()->subDays(31)]);
        $this->product(7, 'Phone Next', brandId: 1, categoryId: 1, variants: [['stock' => 0, 'price' => 90000]]);
        $this->product(8, 'Phone Later', brandId: 1, categoryId: 1, variants: [['stock' => 1, 'price' => 90000]]);
        DB::table('products')->where('id', 7)->update(['a_status' => 7]);
        DB::table('products')->where('id', 8)->update(['status' => 7, 'created_at' => now()->subDays(40)]);

        $this->assertSame([2, 1, 4, 3, 8, 7, 6, 5], $this->shopIds());
        $this->assertSame([2, 1, 8, 7], $this->shopIds(['brand' => 'apple']));
        $this->assertSame([4, 3, 8, 2, 1], array_slice($this->shopIds(['sort_by' => 'price_asc']), 0, 5), 'a price sort is kept');
    }

    public function test_shop_search_adds_the_index_matches_in_relevance_order(): void
    {
        $this->searchIndexReturns([3, 1, 5]);

        $this->assertSame([3, 1, 4, 5], $this->shopSearchIds('powerbank'), 'in stock first, then index order, then name-only matches');
    }

    public function test_shop_search_still_matches_names_when_the_index_is_down(): void
    {
        $engine = Mockery::mock(Engine::class);
        $engine->shouldReceive('keys')->andThrow(new CommunicationException('Connection refused'));
        app(EngineManager::class)->extend('fake', fn () => $engine);
        config(['scout.driver' => 'fake']);

        $this->assertSame([4], $this->shopSearchIds('powerbank'));
    }

    public function test_search_lists_partial_matches_only_when_nothing_matches_every_word(): void
    {
        $strategies = [];
        $this->searchIndexAnswers(function (string $query, array $options) use (&$strategies): array {
            $strategies[] = $options['matchingStrategy'];

            return $options['matchingStrategy'] === 'last' ? [3, 1] : [];
        });

        $this->assertSame([3, 1], $this->getJson('/api/v1/search-products?query=charger+zzz')->assertSuccessful()->json('data.*.id'));
        $this->assertSame('all', $strategies[0]);
    }

    public function test_used_devices_are_either_in_stock_or_out_of_stock(): void
    {
        $this->usedDevices();

        $inStock = $this->getJson('/api/v1/pre-owneds?stock=in_stock')->assertOk();
        $outOfStock = $this->getJson('/api/v1/pre-owneds?stock=out_of_stock')->assertOk();

        $this->assertSame([2, 1], $inStock->json('data.pre_owneds.*.id'));
        $this->assertSame([true, true], $inStock->json('data.pre_owneds.*.is_stock'));
        $this->assertSame([3], $outOfStock->json('data.pre_owneds.*.id'));
        $this->assertSame([false], $outOfStock->json('data.pre_owneds.*.is_stock'));
    }

    public function test_used_device_price_is_the_cheapest_available_unit_for_every_query(): void
    {
        $this->usedDevices();

        foreach (['', '?brand=apple', '?stock=in_stock', '?max_price=42000'] as $query) {
            $cards = collect($this->getJson('/api/v1/pre-owneds'.$query)->assertOk()->json('data.pre_owneds'));

            $this->assertEquals(42000, $cards->firstWhere('id', 1)['final_price'], $query);
            $this->assertEquals(['min' => 42000, 'max' => 45000], $cards->firstWhere('id', 1)['price_range'], $query);
            $this->assertSame(2, $cards->firstWhere('id', 1)['total_pre_owned'], $query);
        }
    }

    public function test_used_devices_sort_by_shown_price_with_sold_out_last(): void
    {
        $this->usedDevices();

        $this->assertSame([2, 1, 3], $this->getJson('/api/v1/pre-owneds?sort_by=price_desc')->json('data.pre_owneds.*.id'));
        $this->assertSame([1, 2, 3], $this->getJson('/api/v1/pre-owneds?sort_by=price_asc')->json('data.pre_owneds.*.id'));
    }

    /**
     * @param  array<int, int>  $ids
     */
    private function searchIndexReturns(array $ids): void
    {
        $engine = Mockery::mock(Engine::class);
        $engine->shouldReceive('keys')->andReturn(collect($ids));

        app(EngineManager::class)->extend('fake', fn () => $engine);
        config(['scout.driver' => 'fake']);
    }

    /**
     * @return array<int, int>
     */
    private function shopSearchIds(string $search): array
    {
        $filters = array_fill_keys(['brand', 'category', 'stock', 'min_price', 'max_price', 'sort_by'], null);

        return app(ProductRepository::class)->paginateShop(['search' => $search, ...$filters], 10, 1)->pluck('id')->all();
    }

    /**
     * @param  \Closure(string, array<string, mixed>): array<int, int>  $answer
     */
    private function searchIndexAnswers(\Closure $answer): void
    {
        $index = Mockery::mock(Indexes::class);
        $index->shouldReceive('search')->andReturnUsing($answer);
        $engine = Mockery::mock(Engine::class);
        $engine->shouldReceive('keys')->andReturnUsing(fn (Builder $builder) => collect(($builder->callback)($index, $builder->query, [])));
        app(EngineManager::class)->extend('fake', fn () => $engine);
        config(['scout.driver' => 'fake']);
    }

    /**
     * @param  array<int, int>  $discounts  percent off per product id
     * @param  array<string, mixed>  $overrides
     */
    private function sliderOffer(int $id, array $discounts, array $overrides = []): void
    {
        DB::table('offers')->insert([
            'id' => $id, 'is_active' => 1, 'show_on_slider' => 1,
            'start_at' => now()->subDays(2), 'end_at' => now()->addDays(2), ...$overrides,
        ]);

        foreach ($discounts as $productId => $percent) {
            DB::table('offer_products')->insert([
                'offer_id' => $id, 'product_id' => $productId, 'discount_type' => 'percentage', 'discount_amount' => $percent,
            ]);
        }
    }

    public function test_used_devices_return_the_latest_change_of_any_unit(): void
    {
        $this->usedDevices();
        DB::table('pre_owneds')->where('product_id', 1)->update(['updated_at' => '2026-12-01 10:00:00']);
        DB::table('pre_owneds')->where('product_id', 1)->where('is_sold', 1)->update(['updated_at' => '2026-12-20 08:30:00']);

        $cards = collect($this->getJson('/api/v1/pre-owneds')->assertOk()->json('data.pre_owneds'))->keyBy('id');

        $this->assertSame('2026-12-20T08:30:00.000000Z', $cards[1]['updated_at']);
    }

    private function usedDevices(): void
    {
        DB::table('pre_owneds')->insert([
            ['product_id' => 1, 'price' => 30000, 'is_sold' => 1],
            ['product_id' => 1, 'price' => 45000, 'is_sold' => 0],
            ['product_id' => 1, 'price' => 42000, 'is_sold' => 0],
            ['product_id' => 2, 'price' => 90000, 'is_sold' => 0],
            ['product_id' => 3, 'price' => 159990, 'is_sold' => 1],
        ]);
    }

    /**
     * @param  array<int, array{stock: int, price: int, discount_fixed?: int}>  $variants
     */
    public function test_listings_mark_coming_soon_products(): void
    {
        DB::table('products')->where('id', 4)->update(['a_status' => 7]);

        $products = collect($this->getJson('/api/v1/new-arrival-products')->assertOk()->json('data.data'))->keyBy('id');

        $this->assertTrue($products[4]['is_upcoming']);
        $this->assertFalse($products[2]['is_upcoming']);
    }

    public function test_coming_soon_products_come_first_unless_sorted_by_price(): void
    {
        DB::table('products')->where('id', 5)->update(['a_status' => 7]);

        $this->assertSame([5, 6, 4, 3, 2, 1], $this->getJson('/api/v1/new-arrival-products')->json('data.data.*.id'));
        $this->assertSame([4, 3, 2, 1, 5, 6], $this->getJson('/api/v1/new-arrival-products?sort_by=price_asc')->json('data.data.*.id'));
    }

    public function test_brand_listing_puts_the_newest_coming_soon_products_first(): void
    {
        DB::table('products')->where('id', 6)->update(['status' => 7]);
        DB::table('products')->where('id', 3)->update(['a_status' => 7]);

        $filters = ['search' => null, 'stock' => null, 'min_price' => null, 'max_price' => null];
        $listing = fn (?string $sortBy) => app(ProductRepository::class)->paginateBrandListing(2, $filters, null, $sortBy, 10)->pluck('id')->all();

        $this->assertSame([6, 3, 4, 5], $listing(null), 'coming soon first, newest of them first, then the usual order');
        $this->assertSame([4, 3, 5, 6], $listing('price_asc'));
    }

    public function test_products_marked_coming_soon_the_old_way_are_upcoming(): void
    {
        $this->assertTrue((new Product)->setRawAttributes(['status' => 7, 'a_status' => 1])->isUpcoming());
        $this->assertFalse((new Product)->setRawAttributes(['status' => 1, 'a_status' => 8])->isUpcoming());
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int, int>
     */
    private function shopIds(array $filters = []): array
    {
        return $this->getJson('/api/v1/shops?'.http_build_query($filters))->assertOk()->json('data.products.data.*.id');
    }

    private function product(int $id, string $name, int $brandId, int $categoryId, array $variants): void
    {
        DB::table('products')->insert([
            'id' => $id,
            'product_name' => $name,
            'slug' => str($name)->slug(),
            'brand_id' => $brandId,
            'category_id' => $categoryId,
            'created_at' => now()->subDays(10 - $id),
        ]);

        foreach ($variants as $variant) {
            $variantId = DB::table('product_variants')->insertGetId(['product_id' => $id, 'stock' => $variant['stock']]);

            DB::table('variant_prices')->insert([
                'product_variant_id' => $variantId,
                'max_retail_price' => $variant['price'],
                'discount_fixed' => $variant['discount_fixed'] ?? null,
            ]);
        }
    }

    private function createSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->string('primary_logo')->nullable();
            $table->boolean('status');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name');
            $table->string('slug');
            $table->string('headline')->nullable();
            $table->string('product_image')->nullable();
            $table->unsignedBigInteger('brand_id');
            $table->unsignedBigInteger('category_id');
            $table->integer('status')->default(1);
            $table->integer('a_status')->nullable();
            $table->integer('numbering')->default(0);
            $table->boolean('is_ecommerce')->default(true);
            $table->boolean('has_official_warranty')->default(false);
            $table->boolean('is_chinese')->default(false);
            $table->boolean('is_unofficial')->default(false);
            $table->boolean('is_refurbished')->default(false);
            $table->integer('purchase_point')->nullable();
            $table->decimal('booking_amount')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->boolean('stock');
            $table->boolean('is_prebook')->default(false);
            $table->string('status')->default('1');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('variant_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_variant_id');
            $table->decimal('max_retail_price', 12)->nullable();
            $table->decimal('discount_percent')->nullable();
            $table->decimal('discount_fixed', 12)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->string('slug')->nullable();
            $table->string('banner')->nullable();
            $table->string('mobile_banner')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active');
            $table->boolean('show_on_slider')->default(false);
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('offer_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('offer_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variant_id')->nullable();
            $table->string('discount_type')->nullable();
            $table->decimal('discount_amount', 12)->nullable();
        });

        Schema::create('pre_owneds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->decimal('price', 12);
            $table->boolean('is_sold');
            $table->string('thumbnail_image')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        foreach (['gift_products', 'product_cares', 'reviews'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->integer('rating')->nullable();
                $table->integer('status')->nullable();
                $table->softDeletes();
            });
        }

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('slug');
            $table->softDeletes();
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            foreach (['slug', 'title', 'description', 'tags', 'primary_logo', 'shop_banner', 'info_banner'] as $column) {
                $table->string($column)->nullable();
            }
            $table->softDeletes();
        });
    }
}
