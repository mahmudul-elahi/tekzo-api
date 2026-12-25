<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\Conversion\SendOrderConversionJob;
use App\Jobs\Order\OrderConfirmJob;
use App\Models\Order\Order;
use App\Models\Order\OrderAttribution;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsConversionSchema;
use Tests\Concerns\BuildsGuestCheckoutSchema;
use Tests\TestCase;

/**
 * The optional `tracking` object of a checkout.
 */
class OrderAttributionTest extends TestCase
{
    use BuildsConversionSchema, BuildsGuestCheckoutSchema;

    /** @var array{product_id: int, variant_id: int} */
    private array $variant;

    /** @var array{district_id: int, area_id: int} */
    private array $area;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildGuestCheckoutSchema();
        $this->buildConversionSchema();
        $this->variant = $this->createPricedVariant(10000);
        $this->area = $this->createDeliveryArea(70);
        config(['services.internal_api.token' => 'internal']);

        Queue::fake([OrderConfirmJob::class]);
        Mail::fake();
    }

    public function test_it_keeps_the_tracking_data_with_the_visitors_own_ip(): void
    {
        $this->placeOrder([
            'fbp' => 'fb.1.1766480000000.1234567890',
            'ttclid' => null,
            'ga_session_id' => 1766480000,
            'user_agent' => 'Mozilla/5.0',
            'consent' => true,
            'unknown' => 'ignored',
        ])->assertOk();

        $this->assertDatabaseHas('order_attributions', [
            'order_id' => Order::sole()->id,
            'fbp' => 'fb.1.1766480000000.1234567890',
            'ttclid' => null,
            'ga_session_id' => '1766480000',
            'user_agent' => 'Mozilla/5.0',
            'ip_address' => '103.4.5.6',
            'consent' => true,
        ]);
    }

    #[DataProvider('unusableTracking')]
    public function test_unusable_tracking_data_never_fails_the_order(mixed $tracking): void
    {
        $this->placeOrder($tracking)->assertOk();

        $this->assertSame(1, Order::count());
        $this->assertNull(OrderAttribution::first()?->fbp);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function unusableTracking(): array
    {
        return [
            'missing' => [null],
            'text instead of an object' => ['nonsense'],
            'nested value' => [['fbp' => ['a' => 'b']]],
            'value too long to be an ID' => [['fbp' => str_repeat('x', 5000)]],
        ];
    }

    public function test_the_order_stands_when_tracking_cannot_be_stored(): void
    {
        Schema::drop('order_attributions');

        $this->placeOrder(['fbp' => 'fb.1.1.1'])->assertOk();

        $this->assertSame(1, Order::count());
    }

    public function test_a_customer_who_refuses_tracking_leaves_no_identifiers(): void
    {
        $this->placeOrder(['fbp' => 'fb.1.1.1', 'user_agent' => 'Mozilla/5.0', 'consent' => false])->assertOk();

        $this->assertDatabaseHas('order_attributions', ['consent' => false, 'fbp' => null, 'user_agent' => null, 'ip_address' => null]);
    }

    public function test_a_customer_who_did_not_answer_is_stored_as_unknown_and_still_reported(): void
    {
        Queue::fake([OrderConfirmJob::class, SendOrderConversionJob::class]);
        config(['conversions.meta.pixel_id' => 'PIXEL', 'conversions.meta.access_token' => 'meta-token']);

        $this->placeOrder(['source_url' => 'https://www.tekzo.com.bd/checkout', 'user_agent' => 'Mozilla/5.0'])->assertOk();

        $attribution = OrderAttribution::sole();
        $this->assertNull($attribution->consent);
        $this->assertSame('https://www.tekzo.com.bd/checkout', $attribution->source_url);
        $this->assertSame('Mozilla/5.0', $attribution->user_agent);
        Queue::assertPushed(SendOrderConversionJob::class, 1);
    }

    private function placeOrder(mixed $tracking): TestResponse
    {
        return $this->postJson('/api/v1/customer/gust-buy-now', [
            'payment_method' => 'cod',
            'email' => 'guest.buyer@gmail.com',
            'phone' => '01712345678',
            'full_name' => 'Guest Buyer',
            'district_id' => $this->area['district_id'],
            'area_id' => $this->area['area_id'],
            'address' => 'House 1',
            'is_agree' => 1,
            'carts' => [['product_id' => $this->variant['product_id'], 'product_variant_id' => $this->variant['variant_id'], 'quantity' => 1]],
            'tracking' => $tracking,
        ], ['X-Internal-Token' => 'internal', 'X-Client-IP' => '103.4.5.6']);
    }
}
