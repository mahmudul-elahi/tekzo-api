<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Resources\Product\SingleProductResource;
use App\Models\Category\Category;
use App\Models\Product\Product;
use App\Models\Product\ProductVariant;
use App\Models\Product\VariantPrice;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The barcode (GTIN) and part number (MPN) on the product detail, which Google and Meta match products by.
 */
class ProductIdentifiersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('slug');
            $table->softDeletes();
        });
        // Read for the description, whatever the product's relations hold
        Schema::create('long_descriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->morphs('model');
        });
    }

    public function test_each_variant_has_its_own_identifiers(): void
    {
        $detail = $this->detail([['gtin' => '0194253401230', 'mpn' => 'A'], ['gtin' => null, 'mpn' => null]]);

        $this->assertSame('0194253401230', $detail['variants'][0]['gtin']);
        $this->assertSame('A', $detail['variants'][0]['mpn']);
        $this->assertNull($detail['variants'][1]['gtin']);
    }

    /**
     * @param  list<array<string, ?string>>  $variants
     */
    #[DataProvider('variantBarcodes')]
    public function test_the_product_has_a_barcode_only_when_all_variants_share_it(array $variants, ?string $expected): void
    {
        $this->assertSame($expected, $this->detail($variants)['gtin']);
    }

    /**
     * @return array<string, array{list<array<string, ?string>>, ?string}>
     */
    public static function variantBarcodes(): array
    {
        return [
            'one variant' => [[['gtin' => '4006381333931']], '4006381333931'],
            'different barcodes' => [[['gtin' => '4006381333931'], ['gtin' => '0194253401230']], null],
            'one still unknown' => [[['gtin' => '4006381333931'], ['gtin' => null]], null],
        ];
    }

    public function test_a_product_without_variants_is_shown_as_out_of_stock_instead_of_failing(): void
    {
        $this->assertSame('OutOfStock', $this->detail([])['seoData']['availability']);
    }

    public function test_a_phone_gets_its_search_text_from_live_data(): void
    {
        $seo = $this->detail([[]], $this->phoneCategory())['seoData'];

        $this->assertStringStartsWith('Phone Price in Bangladesh ', $seo['title']);
        $this->assertSame('Phone price in Bangladesh. In stock. See variants, warranty and EMI options at TEKZO.', $seo['description']);
        $this->assertSame('Phone', $this->detail([[]])['seoData']['title']);
    }

    /**
     * @param  list<array<string, mixed>>  $variants
     */
    #[DataProvider('phonePrices')]
    public function test_the_title_of_a_phone_has_the_lowest_price_that_can_be_bought(array $variants, string $expected): void
    {
        $this->travelTo('2026-12-30');

        $this->assertSame("Phone Price in Bangladesh{$expected}", $this->detail($variants, $this->phoneCategory())['seoData']['title']);
    }

    /**
     * @return array<string, array{list<array<string, mixed>>, string}>
     */
    public static function phonePrices(): array
    {
        return [
            'one price' => [[['price' => 55990], ['price' => 55990]], ': ৳55,990'],
            'cheaper one sold out' => [[['price' => 34000, 'stock' => false], ['price' => 41500]], ': ৳41,500'],
            'one without a price' => [[['price' => 0], ['price' => 41500], ['price' => 43000]], ': from ৳41,500'],
            'with a discount' => [[['price' => 50000, 'discount' => 2000]], ': ৳48,000'],
            'all sold out' => [[['price' => 28000, 'stock' => false]], ' December 2026'],
        ];
    }

    private function phoneCategory(): Category
    {
        $devices = (new Category)->forceFill(['id' => 83, 'slug' => 'electronic-devices'])->setRelation('parent', null);
        $phones = (new Category)->forceFill(['id' => 9, 'slug' => 'mobile-and-tablets'])->setRelation('parent', $devices);

        return (new Category)->forceFill(['id' => 73, 'slug' => 'iphone'])->setRelation('parent', $phones);
    }

    /**
     * @param  list<array<string, mixed>>  $variants  the columns of each variant, and its 'price' and 'discount' in taka
     * @return array<string, mixed>
     */
    private function detail(array $variants, ?Category $category = null): array
    {
        $product = (new Product)->forceFill(['id' => 1, 'slug' => 'phone', 'product_name' => 'Phone']);

        foreach (['brand', 'giftProduct', 'resolved_coupon'] as $relation) {
            $product->setRelation($relation, null);
        }

        $product->setRelation('category', $category);

        foreach (['cares', 'videos', 'specificationItems', 'seos'] as $relation) {
            $product->setRelation($relation, new Collection);
        }

        $product->setRelation('variants', new Collection(array_map(
            fn (array $variant): ProductVariant => (new ProductVariant)
                ->forceFill(['stock' => true, ...Arr::except($variant, ['price', 'discount'])])
                ->setRelation('price', (new VariantPrice)->forceFill([
                    'max_retail_price' => $variant['price'] ?? 0,
                    'discount_fixed' => $variant['discount'] ?? 0,
                ]))
                ->setRelation('offerProduct', null)
                ->setRelation('attributeValues', new Collection),
            $variants,
        )));

        return SingleProductResource::make($product)->resolve();
    }
}
