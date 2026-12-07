<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Repositories\PreOwned\PreOwnedRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Pre-owned units whose product is switched off for online sale loaded with a null
 * product: the detail endpoint returned 500 and the lists linked to /null.
 */
class PreOwnedHiddenProductTest extends TestCase
{
    private const int VISIBLE = 1;

    private const int HIDDEN = 2;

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
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('pre_owneds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->boolean('is_sold')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('pre_owned_attributes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pre_owned_id');
        });

        DB::table('products')->insert([
            ['id' => 10, 'product_name' => 'iPhone 14', 'slug' => 'iphone-14', 'is_ecommerce' => true],
            ['id' => 20, 'product_name' => 'iPhone 12', 'slug' => 'iphone-12', 'is_ecommerce' => false],
        ]);
        DB::table('pre_owneds')->insert([
            ['id' => self::VISIBLE, 'product_id' => 10],
            ['id' => self::HIDDEN, 'product_id' => 20],
        ]);
    }

    public function test_detail_of_a_hidden_product_is_not_found(): void
    {
        $this->getJson('/api/v1/product/iphone-12?preOwnedId='.self::HIDDEN)->assertNotFound();
    }

    public function test_latest_unsold_skips_hidden_products(): void
    {
        $this->assertSame([self::VISIBLE], app(PreOwnedRepository::class)->latestUnsold()->modelKeys());
    }

    public function test_related_items_skip_hidden_products(): void
    {
        $this->assertSame([self::VISIBLE], app(PreOwnedRepository::class)->randomExcept([], 5)->modelKeys());
    }
}
