<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Contact\Contact;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsGuestCheckoutSchema;
use Tests\TestCase;

/**
 * One product that was switched off for online sale (or deleted) after a customer saved it
 * made their whole cart and wishlist answer 500 on every page.
 */
class UnavailableSavedProductTest extends TestCase
{
    use BuildsGuestCheckoutSchema;

    private const string CART = '/api/v1/customer/carts';

    private const string WISHLIST = '/api/v1/customer/wishlists';

    /** @var array{product_id: int, variant_id: int} */
    private array $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildGuestCheckoutSchema();
        $this->buildCartSchema();
        $this->buildWishlistSchema();
        $this->buildVariantColorSchema();

        $this->variant = $this->createPricedVariant(10000);
        $customer = Contact::query()->create(['name' => 'Rahim', 'phone' => '+8801711111111']);
        $item = ['product_id' => $this->variant['product_id'], 'product_variant_id' => $this->variant['variant_id'], 'unit_price' => 10000, 'quantity' => 1];

        $cartId = DB::table('carts')->insertGetId(['contact_id' => $customer->id]);
        DB::table('cart_items')->insert(['cart_id' => $cartId, ...$item]);
        $wishlistId = DB::table('wishlists')->insertGetId(['contact_id' => $customer->id]);
        DB::table('wishlist_items')->insert(['wishlist_id' => $wishlistId, ...$item]);

        DB::table('attributes')->insert(['id' => 1, 'name' => 'Color']);
        DB::table('attribute_values')->insert(['id' => 5, 'attribute_id' => 1, 'value' => 'Black']);
        DB::table('variant_attribute_values')->insert(['product_variant_id' => $this->variant['variant_id'], 'attribute_value_id' => 5]);
        DB::table('product_images')->insert([
            'product_id' => $this->variant['product_id'], 'attribute_value_id' => 5, 'is_primary' => true, 'image_path' => 'https://cdn.test/black.webp',
        ]);

        Sanctum::actingAs($customer, ['*'], 'sanctum');
        Sanctum::actingAs($customer, ['*'], 'customer');
    }

    /**
     * @param  array<string, mixed>  $change
     */
    #[DataProvider('productChanges')]
    public function test_the_cart_still_shows_the_product(array $change): void
    {
        DB::table('products')->where('id', $this->variant['product_id'])->update($change);

        $this->getJson(self::CART)
            ->assertOk()
            ->assertJsonPath('data.cartItems.0.product', ['name' => 'Test Phone', 'image' => 'https://cdn.test/black.webp'])
            ->assertJsonPath('data.cartItems.0.variant.0.value', 'Black');
    }

    /**
     * @param  array<string, mixed>  $change
     */
    #[DataProvider('productChanges')]
    public function test_the_wishlist_still_shows_the_product(array $change): void
    {
        DB::table('products')->where('id', $this->variant['product_id'])->update($change);

        $this->getJson(self::WISHLIST)
            ->assertOk()
            ->assertJsonPath('data.items.0.product', ['name' => 'Test Phone', 'image' => 'https://cdn.test/black.webp']);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function productChanges(): array
    {
        return [
            'still for sale' => [['is_ecommerce' => true]],
            'switched off for online sale' => [['is_ecommerce' => false]],
            'deleted' => [['deleted_at' => '2026-12-24 00:00:00']],
        ];
    }

    public function test_a_product_whose_row_is_gone_does_not_break_the_cart_or_wishlist(): void
    {
        DB::table('products')->delete();

        $this->getJson(self::CART)->assertOk()->assertJsonPath('data.cartItems.0.product', ['name' => null, 'image' => null]);
        $this->getJson(self::WISHLIST)->assertOk()->assertJsonPath('data.items.0.product', ['name' => null, 'image' => null]);
    }

    private function buildWishlistSchema(): void
    {
        Schema::create('wishlists', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->double('sub_total')->default(0);
            $table->double('grand_total')->default(0);
            $table->timestamps();
        });

        Schema::create('wishlist_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('wishlist_id');
            $table->boolean('is_select')->default(true);
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('product_variant_id')->nullable();
            $table->double('unit_price')->default(0);
            $table->unsignedInteger('quantity')->default(1);
            $table->string('discount_type')->nullable();
            $table->double('discount_amount')->default(0);
            $table->timestamps();
        });
    }

    private function buildVariantColorSchema(): void
    {
        foreach (['brands', 'categories', 'attributes'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->softDeletes();
                $table->timestamps();
            });
        }

        Schema::create('attribute_values', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('attribute_id');
            $table->string('value');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('variant_attribute_values', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('attribute_value_id');
            $table->timestamps();
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('attribute_value_id')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->string('image_path');
            $table->softDeletes();
            $table->timestamps();
        });
    }
}
