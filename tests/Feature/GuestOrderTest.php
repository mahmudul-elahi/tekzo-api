<?php

namespace Tests\Feature;

use App\Enums\OnlinePaymentStatusEnum;
use App\Jobs\Order\OrderConfirmJob;
use App\Mail\Customer\GuestAccountCreatedMail;
use App\Models\Contact\Contact;
use App\Models\Order\Order;
use App\Services\Order\OrderPaymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsGuestCheckoutSchema;
use Tests\TestCase;

class GuestOrderTest extends TestCase
{
    use BuildsGuestCheckoutSchema;

    private const string URL = '/api/v1/customer/gust-buy-now';

    /** @var array{product_id: int, variant_id: int} */
    private array $variant;

    /** @var array{district_id: int, area_id: int} */
    private array $area;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildGuestCheckoutSchema();

        // 10,000 with 10% off; Gulshan-2 delivery costs 70.
        $this->variant = $this->createPricedVariant(10000, discountPercent: 10);
        $this->area = $this->createDeliveryArea(70);
    }

    public function test_cod_order_charges_care_on_the_discounted_price_and_returns_an_access_token(): void
    {
        Queue::fake([OrderConfirmJob::class]);
        $careId = $this->createProductCare(5);

        $response = $this->postJson(self::URL, $this->orderPayload(['carts' => [$this->line(quantity: 2, careId: $careId)]]));

        // 2 x 10,000 = 20,000, less 10% = 18,000; care 5% of 18,000 = 900; plus 70 shipping.
        $order = Order::sole();
        $response->assertOk()
            ->assertJsonPath('data.invoice_number', $order->invoice_number)
            ->assertJsonPath('data.access_token', $order->access_token);
        $this->assertSame(40, strlen($order->access_token));
        $this->assertEquals(18900, $order->sub_total);
        $this->assertEquals(0, $order->discount_total);
        $this->assertEquals(70, $order->shipping_charge);
        $this->assertEquals(18970, $order->grand_total);
        $this->assertSame((string) OnlinePaymentStatusEnum::Pending->value, $order->payment_status);
        Queue::assertPushed(OrderConfirmJob::class, fn (OrderConfirmJob $job) => true);
    }

    public function test_returns_422_when_a_line_asks_for_more_than_10_units(): void
    {
        $response = $this->postJson(self::URL, $this->orderPayload(['carts' => [$this->line(quantity: 11)]]));

        $response->assertUnprocessable()->assertJsonValidationErrors(['carts.0.quantity']);
        $this->assertSame(0, Order::count());
    }

    public function test_coupon_minimum_purchase_ignores_shipping_and_returns_400(): void
    {
        // The order's sub total is 9,000 (one unit after 10% off); with shipping it would be 9,070.
        $this->createCoupon(['code' => 'MIN9050', 'discount_type' => 'fixed', 'discount_value' => 500, 'min_purchase_amount' => 9050]);

        $response = $this->postJson(self::URL, $this->orderPayload(['coupon_code' => 'MIN9050']));

        $response->assertStatus(400)->assertJsonPath('message', 'Minimum purchase amount of 9050 required');
        $this->assertSame(0, Order::count());
    }

    public function test_applies_a_valid_coupon_before_shipping_and_logs_its_use(): void
    {
        Queue::fake([OrderConfirmJob::class]);
        $couponId = $this->createCoupon(['code' => 'SAVE500', 'discount_type' => 'fixed', 'discount_value' => 500]);

        $response = $this->postJson(self::URL, $this->orderPayload(['coupon_code' => 'SAVE500']));

        $response->assertOk();
        $order = Order::sole();
        $this->assertEquals(9000, $order->sub_total);
        $this->assertEquals(500, $order->discount_total);
        $this->assertEquals(8570, $order->grand_total);
        $this->assertSame('SAVE500', $order->coupon_code);
        $this->assertDatabaseHas('customer_coupon_logs', ['new_coupon_id' => $couponId, 'contact_id' => $order->contact_id]);
    }

    public function test_returns_400_when_a_customer_with_the_same_phone_already_used_the_coupon(): void
    {
        $couponId = $this->createCoupon(['code' => 'ONCE', 'discount_type' => 'fixed', 'discount_value' => 500]);
        $earlierContactId = DB::table('contacts')->insertGetId(['name' => 'Rahim', 'email' => 'other@gmail.com', 'phone' => '01712345678']);
        DB::table('customer_coupon_logs')->insert(['new_coupon_id' => $couponId, 'contact_id' => $earlierContactId, 'used_at' => now()]);

        $response = $this->postJson(self::URL, $this->orderPayload(['coupon_code' => 'ONCE']));

        $response->assertStatus(400)->assertJsonPath('message', 'You have already used this coupon');
        $this->assertSame(0, Order::count());
    }

    public function test_a_booking_request_without_a_booking_amount_charges_the_full_total(): void
    {
        $this->partialMock(OrderPaymentService::class, function ($mock) {
            $mock->shouldReceive('startSslCommerz')
                ->once()
                ->withArgs(fn (Order $order, mixed $amount) => (float) $amount === 9070.0)
                ->andReturn(['status' => 'SUCCESS']);
        });

        $response = $this->postJson(self::URL, $this->orderPayload(['payment_method' => 'online', 'booking_amount_only' => 1]));

        $response->assertOk();
    }

    public function test_a_new_email_creates_an_account_and_emails_its_password(): void
    {
        Queue::fake([OrderConfirmJob::class]);
        Mail::fake();

        $this->postJson(self::URL, $this->orderPayload())->assertOk();

        $contact = Contact::sole();
        $this->assertSame('guest.buyer@gmail.com', $contact->email);
        $this->assertSame('active', $contact->status);
        $this->assertSame($contact->id, Order::sole()->contact_id);
        Mail::assertQueued(GuestAccountCreatedMail::class, function (GuestAccountCreatedMail $mail) use ($contact) {
            return $mail->hasTo('guest.buyer@gmail.com')
                && $mail->loginEmail === 'guest.buyer@gmail.com'
                && Hash::check($mail->password, $contact->password);
        });
    }

    public function test_an_earlier_guest_with_the_same_email_gets_a_password_instead_of_a_second_record(): void
    {
        Queue::fake([OrderConfirmJob::class]);
        Mail::fake();
        $guestId = DB::table('contacts')->insertGetId(['name' => 'Guest Buyer', 'email' => 'guest.buyer@gmail.com', 'phone' => '01712345678']);

        $this->postJson(self::URL, $this->orderPayload())->assertOk();

        $contact = Contact::sole();
        $this->assertSame($guestId, $contact->id);
        $this->assertNotNull($contact->password);
        Mail::assertQueued(GuestAccountCreatedMail::class, fn (GuestAccountCreatedMail $mail) => Hash::check($mail->password, $contact->password));
    }

    public function test_a_registered_email_keeps_the_account_and_sends_no_password(): void
    {
        Queue::fake([OrderConfirmJob::class]);
        Mail::fake();
        $customerId = DB::table('contacts')->insertGetId(['name' => 'Rahim', 'email' => 'guest.buyer@gmail.com', 'phone' => '01712345678', 'password' => Hash::make('their-own-password')]);

        $this->postJson(self::URL, $this->orderPayload())->assertOk();

        $this->assertSame($customerId, Order::sole()->contact_id);
        $this->assertTrue(Hash::check('their-own-password', Contact::sole()->password));
        Mail::assertNotQueued(GuestAccountCreatedMail::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function orderPayload(array $overrides = []): array
    {
        return [
            'full_name' => 'Guest Buyer',
            'email' => 'guest.buyer@gmail.com',
            'phone' => '01712345678',
            'district_id' => $this->area['district_id'],
            'area_id' => $this->area['area_id'],
            'address' => 'House 1, Road 1',
            'payment_method' => 'cod',
            'is_agree' => 1,
            'carts' => [$this->line()],
            ...$overrides,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function line(int $quantity = 1, ?int $careId = null): array
    {
        return array_filter([
            'product_id' => $this->variant['product_id'],
            'product_variant_id' => $this->variant['variant_id'],
            'quantity' => $quantity,
            'care_id' => $careId,
        ], fn ($value) => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createCoupon(array $attributes): int
    {
        return DB::table('new_coupons')->insertGetId(['status' => true, ...$attributes]);
    }
}
