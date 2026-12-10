<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsGuestCheckoutSchema;
use Tests\TestCase;

class GuestCouponQuoteTest extends TestCase
{
    use BuildsGuestCheckoutSchema;

    private const string URL = '/api/v1/customer/gust-check-coupon';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildGuestCheckoutSchema();
    }

    public function test_quote_prices_care_on_the_regular_price_like_the_order(): void
    {
        $variant = $this->createPricedVariant(10000, discountPercent: 10);
        $careId = $this->createProductCare(5);
        DB::table('new_coupons')->insert(['code' => 'TENPC', 'discount_type' => 'percentage', 'discount_value' => 10, 'status' => true]);

        $response = $this->postJson(self::URL, [
            'coupon_code' => 'TENPC',
            'carts' => [['product_id' => $variant['product_id'], 'product_variant_id' => $variant['variant_id'], 'quantity' => 2, 'care_id' => $careId]],
        ]);

        // 2 x 10,000 less 10% = 18,000, plus 5% care on 20,000 = 19,000; the coupon takes 10% of the 18,000 of goods.
        $response->assertOk()
            ->assertJsonPath('data.sub_total', 19000)
            ->assertJsonPath('data.discount_amount', 1800)
            ->assertJsonPath('data.grand_total', 17200);
    }

    public function test_returns_400_when_the_given_email_already_used_the_coupon(): void
    {
        $variant = $this->createPricedVariant(10000);
        $couponId = DB::table('new_coupons')->insertGetId(['code' => 'ONCE', 'discount_type' => 'fixed', 'discount_value' => 500, 'status' => true]);
        $contactId = DB::table('contacts')->insertGetId(['name' => 'Rahim', 'email' => 'rahim@gmail.com', 'phone' => '01700000000']);
        DB::table('customer_coupon_logs')->insert(['new_coupon_id' => $couponId, 'contact_id' => $contactId, 'used_at' => now()]);

        $response = $this->postJson(self::URL, [
            'coupon_code' => 'ONCE',
            'email' => 'rahim@gmail.com',
            'carts' => [['product_id' => $variant['product_id'], 'product_variant_id' => $variant['variant_id'], 'quantity' => 1]],
        ]);

        $response->assertStatus(400)->assertJsonPath('message', 'You have already used this coupon');
    }
}
