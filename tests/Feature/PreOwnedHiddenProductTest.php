<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Product\Product;
use App\Repositories\PreOwned\PreOwnedRepository;
use App\Repositories\Product\ProductRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Switching a product off for online sale stops the new one from being sold. Its used units
 * stay on sale: hiding them turned their Google pages into 404s.
 */
class PreOwnedHiddenProductTest extends TestCase
{
    private const int VISIBLE = 1;

    private const int HIDDEN = 2;

    private const int DELETED = 3;

    private const int SOLD = 4;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name');
            $table->string('headline')->nullable();
            $table->string('slug');
            $table->text('short_description')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->boolean('is_ecommerce');
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('pre_owneds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variant_id')->nullable();
            $table->double('price')->default(0);
            $table->boolean('is_sold')->default(false);
            $table->string('thumbnail_image')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        foreach (['brands', 'categories'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug');
                $table->string('primary_logo')->nullable();
                $table->string('shop_banner')->nullable();
                $table->unsignedTinyInteger('status')->default(1);
                $table->softDeletes();
            });
        }

        foreach (['pre_owned_attributes', 'pre_owned_images'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('pre_owned_id');
                $table->softDeletes();
            });
        }

        Schema::create('pre_owned_product_seos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
        });

        Schema::create('product_specifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->softDeletes();
        });

        DB::table('brands')->insert([['id' => 1, 'name' => 'Apple', 'slug' => 'apple'], ['id' => 2, 'name' => 'Honor', 'slug' => 'honor']]);
        DB::table('categories')->insert(['id' => 1, 'name' => 'iPhone', 'slug' => 'iphone']);
        DB::table('products')->insert([
            ['id' => 10, 'product_name' => 'iPhone 14', 'slug' => 'iphone-14', 'brand_id' => 1, 'category_id' => 1, 'is_ecommerce' => true, 'deleted_at' => null],
            ['id' => 20, 'product_name' => 'Honor 300', 'slug' => 'honor-300', 'brand_id' => 2, 'category_id' => 1, 'is_ecommerce' => false, 'deleted_at' => null],
            ['id' => 30, 'product_name' => 'iPhone 11', 'slug' => 'iphone-11', 'brand_id' => 1, 'category_id' => 1, 'is_ecommerce' => true, 'deleted_at' => '2026-12-01 00:00:00'],
            ['id' => 40, 'product_name' => 'iPhone 12', 'slug' => 'iphone-12', 'brand_id' => 1, 'category_id' => 1, 'is_ecommerce' => false, 'deleted_at' => null],
        ]);
        DB::table('pre_owneds')->insert([
            ['id' => self::VISIBLE, 'product_id' => 10, 'price' => 40000, 'is_sold' => false],
            ['id' => self::HIDDEN, 'product_id' => 20, 'price' => 30000, 'is_sold' => false],
            ['id' => self::DELETED, 'product_id' => 30, 'price' => 20000, 'is_sold' => false],
            ['id' => self::SOLD, 'product_id' => 40, 'price' => 25000, 'is_sold' => true],
        ]);
    }

    public function test_the_used_page_of_a_switched_off_product_lists_its_units(): void
    {
        $this->getJson('/api/v1/pre-owneds/honor-300/products')
            ->assertOk()
            ->assertJsonPath('data.preOwneds.0.id', self::HIDDEN)
            ->assertJsonPath('data.preOwneds.0.product_name', 'Honor 300')
            ->assertJsonPath('data.preOwneds.0.is_stock', true)
            ->assertJsonPath('data.brand.name', 'Honor')
            ->assertJsonPath('data.seoData.title', 'Honor 300');
    }

    public function test_the_used_page_stays_open_when_every_unit_is_sold(): void
    {
        $this->getJson('/api/v1/pre-owneds/iphone-12/products')->assertOk()->assertJsonPath('data.preOwneds.0.is_stock', false);
    }

    public function test_the_used_page_of_a_deleted_product_is_not_found(): void
    {
        $this->getJson('/api/v1/pre-owneds/iphone-11/products')->assertNotFound();
        $this->getJson('/api/v1/product/iphone-11?preOwnedId='.self::DELETED)->assertNotFound();
    }

    public function test_the_marketplace_has_a_shelf_and_a_brand_for_a_switched_off_product(): void
    {
        $this->assertSame(['iphone-14', 'honor-300'], app(ProductRepository::class)->paginateWithAvailablePreOwned([], 10)->pluck('slug')->all());
        $this->getJson('/api/v1/pre-owneds/brands')->assertOk()->assertJsonPath('data.*.slug', ['apple', 'honor']);
    }

    public function test_the_used_list_has_every_model_that_is_not_deleted_in_stock_first(): void
    {
        $filters = array_fill_keys(['brand', 'category', 'search', 'stock', 'min_price', 'max_price', 'sort_by'], null);

        $this->assertSame(['iphone-14', 'honor-300', 'iphone-12'], app(ProductRepository::class)->paginateWithPreOwnedUnits($filters, 10)->pluck('slug')->all());
    }

    public function test_latest_unsold_leaves_out_only_sold_units_and_deleted_products(): void
    {
        $this->assertSame([self::HIDDEN, self::VISIBLE], app(PreOwnedRepository::class)->latestUnsold()->modelKeys());
    }

    public function test_related_items_are_unsold_units_that_have_a_product_to_link_to(): void
    {
        $related = app(PreOwnedRepository::class)->randomExcept([], 5);

        $this->assertEqualsCanonicalizing([self::VISIBLE, self::HIDDEN], $related->modelKeys());
        $this->assertEqualsCanonicalizing(['iphone-14', 'honor-300'], $related->pluck('product.slug')->all());
    }

    public function test_the_new_product_stays_hidden(): void
    {
        $this->assertSame(['iphone-14'], Product::query()->pluck('slug')->all());
    }
}
