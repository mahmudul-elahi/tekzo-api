<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A product page that is gone tells the website where its visitors can go instead.
 */
class RetiredProductPageTest extends TestCase
{
    use CreatesPreOwnedSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createPreOwnedSchema();

        // Counted when the product page is looked up
        Schema::create('product_views', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
        });
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedTinyInteger('rating');
            $table->unsignedTinyInteger('status');
            $table->softDeletes();
        });

        DB::table('categories')->insert([
            ['id' => 1, 'name' => 'iPhone', 'slug' => 'iphone', 'status' => 1],
            ['id' => 2, 'name' => 'Old', 'slug' => 'old', 'status' => 0],
        ]);
        DB::table('products')->insert([
            ['id' => 1, 'product_name' => 'iPhone 14', 'slug' => 'iphone-14', 'category_id' => 1, 'is_ecommerce' => false, 'deleted_at' => null],
            ['id' => 2, 'product_name' => 'iPhone X', 'slug' => 'iphone-x', 'category_id' => 1, 'is_ecommerce' => false, 'deleted_at' => null],
            ['id' => 3, 'product_name' => 'iPhone 8', 'slug' => 'iphone-8', 'category_id' => 1, 'is_ecommerce' => true, 'deleted_at' => '2026-12-01 00:00:00'],
            ['id' => 4, 'product_name' => 'Pager', 'slug' => 'pager', 'category_id' => 2, 'is_ecommerce' => false, 'deleted_at' => null],
        ]);
        DB::table('pre_owneds')->insert([['product_id' => 1, 'is_sold' => true], ['product_id' => 3, 'is_sold' => false]]);
    }

    #[DataProvider('pages')]
    public function test_a_missing_product_points_to_the_closest_page(string $slug, ?string $expected): void
    {
        $this->getJson("/api/v1/product/{$slug}")->assertNotFound()->assertJsonPath('data.redirect_to', $expected);
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function pages(): array
    {
        return [
            'switched off with used units' => ['iphone-14', '/used-device/iphone-14'],
            'switched off without used units' => ['iphone-x', '/categories/iphone'],
            'deleted, so its used page is gone too' => ['iphone-8', '/categories/iphone'],
            'its category is switched off' => ['pager', null],
            'never existed' => ['nokia-3310', null],
        ];
    }
}
