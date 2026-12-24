<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\Order\OrderConfirmJob;
use App\Models\Address\CustomerAddress;
use App\Models\Contact\Contact;
use App\Models\Order\Order;
use App\Models\Order\OrderList;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsGuestCheckoutSchema;
use Tests\TestCase;

class CheckoutDeliveryTest extends TestCase
{
    use BuildsGuestCheckoutSchema;

    private const string URL = '/api/v1/customer/checkouts';

    private Contact $customer;

    /** @var array{district_id: int, area_id: int} */
    private array $area;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildGuestCheckoutSchema();

        Schema::table('orders', function (Blueprint $table) {
            $table->string('recipient_name', 150)->nullable();
            $table->string('recipient_phone', 20)->nullable();
        });

        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->unsignedBigInteger('new_district_id')->nullable();
            $table->unsignedBigInteger('area_id')->nullable();
            $table->string('recipient_name', 150)->nullable();
            $table->string('recipient_phone', 20)->nullable();
            $table->string('street')->nullable();
            $table->string('type')->default('other');
            $table->string('label')->nullable();
            $table->boolean('is_default_shipping')->default(false);
            $table->boolean('is_default_billing')->default(false);
            $table->timestamps();
        });

        $this->buildCartSchema();

        Queue::fake([OrderConfirmJob::class]);

        $this->area = $this->createDeliveryArea(70);
        $variant = $this->createPricedVariant(10000);
        $this->customer = Contact::query()->create(['name' => 'Rahim', 'phone' => '+8801711111111', 'email' => 'rahim@example.com']);

        $cartId = DB::table('carts')->insertGetId(['contact_id' => $this->customer->id, 'tenant_id' => 1]);
        DB::table('cart_items')->insert([
            'cart_id' => $cartId,
            'product_id' => $variant['product_id'],
            'product_variant_id' => $variant['variant_id'],
            'unit_price' => 10000,
            'quantity' => 1,
        ]);

        Sanctum::actingAs($this->customer, ['*'], 'sanctum');
        Sanctum::actingAs($this->customer, ['*'], 'customer');
    }

    public function test_the_order_keeps_a_copy_of_the_address_after_the_saved_address_changes(): void
    {
        $address = $this->createAddress();

        $this->postJson(self::URL, ['payment_method' => 'cod', 'shipping_address_id' => $address->id])->assertOk();
        $address->update(['street' => 'Moved away', 'area_id' => null]);

        $order = Order::sole();
        $this->assertSame('House 12, Road 5', $order->address);
        $this->assertEquals($this->area['area_id'], $order->area_id);
        $this->assertEquals($this->area['district_id'], $order->new_district_id);
        $this->assertSame('Dhaka, Gulshan-2, House 12, Road 5', $order->getFullAddress());
    }

    public function test_the_order_goes_to_the_saved_addresses_recipient(): void
    {
        $address = $this->createAddress(['recipient_name' => 'Karim Uddin', 'recipient_phone' => '+8801812345678']);

        $this->postJson(self::URL, ['payment_method' => 'cod', 'shipping_address_id' => $address->id])->assertOk();

        $this->assertDatabaseHas('orders', ['recipient_name' => 'Karim Uddin', 'recipient_phone' => '+8801812345678']);
    }

    public function test_a_recipient_given_at_checkout_overrides_the_saved_addresses_recipient(): void
    {
        $address = $this->createAddress(['recipient_name' => 'Karim Uddin', 'recipient_phone' => '+8801812345678']);

        $this->postJson(self::URL, [
            'payment_method' => 'cod',
            'shipping_address_id' => $address->id,
            'recipient_name' => 'Salma Begum',
            'recipient_phone' => '01912-345678',
        ])->assertOk();

        $this->assertDatabaseHas('orders', ['recipient_name' => 'Salma Begum', 'recipient_phone' => '+8801912345678']);
    }

    public function test_an_order_for_the_customer_themselves_has_no_recipient(): void
    {
        $address = $this->createAddress();

        $this->postJson(self::URL, ['payment_method' => 'cod', 'shipping_address_id' => $address->id])->assertOk();

        $this->assertDatabaseHas('orders', ['recipient_name' => null, 'recipient_phone' => null]);
    }

    public function test_returns_422_for_a_checkout_recipient_without_a_phone_number(): void
    {
        $address = $this->createAddress();

        $this->postJson(self::URL, ['payment_method' => 'cod', 'shipping_address_id' => $address->id, 'recipient_name' => 'Salma Begum'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['recipient_phone' => 'Enter the phone number of the person receiving the order']);

        $this->assertSame(0, Order::count());
    }

    public function test_a_checkout_sent_again_returns_the_same_order_although_the_cart_is_empty_by_then(): void
    {
        (require database_path('migrations/2026_12_24_080000_create_order_attempts_table.php'))->up();
        $body = ['payment_method' => 'cod', 'shipping_address_id' => $this->createAddress()->id];

        $first = $this->withHeader('Idempotency-Key', 'one-checkout')->postJson(self::URL, $body)->assertOk();
        $this->assertDatabaseEmpty('cart_items');
        $second = $this->withHeader('Idempotency-Key', 'one-checkout')->postJson(self::URL, $body)->assertOk();

        $this->assertSame($first->json(), $second->json());
        $this->assertSame(1, Order::count());
    }

    public function test_a_product_switched_off_for_online_sale_cannot_be_ordered(): void
    {
        DB::table('products')->update(['is_ecommerce' => false]);

        $this->postJson(self::URL, ['payment_method' => 'cod', 'shipping_address_id' => $this->createAddress()->id])
            ->assertBadRequest()
            ->assertJsonPath('message', 'Test Phone is no longer available. Please remove it from your cart and try again.');

        $this->assertSame(0, Order::count());
        $this->assertDatabaseCount('cart_items', 1);
    }

    public function test_a_used_unit_of_a_switched_off_product_can_be_ordered(): void
    {
        $unitId = $this->putUsedUnitInCart(['is_sold' => false]);

        $this->postJson(self::URL, ['payment_method' => 'cod', 'shipping_address_id' => $this->createAddress()->id])->assertOk();

        $this->assertDatabaseHas('order_lists', ['pre_owned_id' => $unitId, 'product_price' => 30000]);
        $this->assertSame('Test Phone', OrderList::sole()->product?->product_name);
    }

    public function test_a_used_unit_sold_while_it_was_in_the_cart_cannot_be_ordered(): void
    {
        $this->putUsedUnitInCart(['is_sold' => true]);

        $this->postJson(self::URL, ['payment_method' => 'cod', 'shipping_address_id' => $this->createAddress()->id])
            ->assertBadRequest()
            ->assertJsonPath('message', 'Test Phone is no longer available. Please remove it from your cart and try again.');

        $this->assertSame(0, Order::count());
    }

    /**
     * Swap the cart's phone for a used one of a product that is switched off for online sale.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function putUsedUnitInCart(array $attributes): int
    {
        Schema::create('pre_owneds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->double('purchase_point')->default(0);
            $table->boolean('is_sold');
            $table->softDeletes();
            $table->timestamps();
        });
        DB::table('products')->update(['is_ecommerce' => false]);
        $unitId = DB::table('pre_owneds')->insertGetId(['product_id' => DB::table('products')->value('id'), ...$attributes]);
        DB::table('cart_items')->update(['pre_owned_id' => $unitId, 'unit_price' => 30000]);

        return $unitId;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createAddress(array $attributes = []): CustomerAddress
    {
        return CustomerAddress::query()->create([
            'contact_id' => $this->customer->id,
            'new_district_id' => $this->area['district_id'],
            'area_id' => $this->area['area_id'],
            'street' => 'House 12, Road 5',
            'type' => 'home',
            'label' => 'Home',
            ...$attributes,
        ]);
    }
}
