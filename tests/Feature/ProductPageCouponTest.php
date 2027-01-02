<?php

namespace Tests\Feature;

use App\Http\Resources\Concerns\ResolvesProductCoupon;
use App\Repositories\Coupon\CouponRepository;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsGuestCheckoutSchema;
use Tests\TestCase;

/**
 * Product pages only show coupons that checkout will accept.
 */
class ProductPageCouponTest extends TestCase
{
    use BuildsGuestCheckoutSchema;

    private const int PRODUCT_ID = 7;

    private const int PRE_OWNED_ID = 9;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildGuestCheckoutSchema();
    }

    public function test_sends_the_discount_type_and_minimum_purchase(): void
    {
        $this->createPublicCoupon(['discount_type' => 'percentage', 'discount_value' => 10, 'min_purchase_amount' => 5000]);

        $this->assertSame(
            ['code' => 'SAVE', 'discount_type' => 'percentage', 'amount' => 10.0, 'min_purchase_amount' => 5000.0],
            $this->couponOnProductPage(),
        );
    }

    public function test_sends_no_minimum_purchase_when_the_coupon_has_none(): void
    {
        $this->createPublicCoupon();

        $this->assertNull($this->couponOnProductPage()['min_purchase_amount']);
    }

    public function test_hides_a_deleted_coupon(): void
    {
        $this->createPublicCoupon(['deleted_at' => now()]);

        $this->assertNoCouponShown();
    }

    public function test_hides_a_coupon_whose_scope_was_removed(): void
    {
        $this->createPublicCoupon(scope: ['deleted_at' => now()]);

        $this->assertNoCouponShown();
    }

    public function test_hides_a_coupon_once_its_usage_limit_is_reached(): void
    {
        $couponId = $this->createPublicCoupon(['usage_limit' => 2]);
        $this->useCoupon($couponId, contactId: 1);

        $this->assertSame('SAVE', $this->couponOnProductPage()['code']);

        $this->useCoupon($couponId, contactId: 2);

        $this->assertNoCouponShown();
    }

    public function test_a_usage_limit_of_zero_means_no_limit(): void
    {
        $this->useCoupon($this->createPublicCoupon(['usage_limit' => 0]), contactId: 1);

        $this->assertSame('SAVE', $this->couponOnProductPage()['code']);
    }

    /**
     * A public coupon for every product and used phone.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $scope
     */
    private function createPublicCoupon(array $attributes = [], array $scope = []): int
    {
        $couponId = DB::table('new_coupons')->insertGetId([
            'code' => 'SAVE',
            'discount_type' => 'fixed',
            'discount_value' => 200,
            'is_public' => true,
            ...$attributes,
        ]);
        DB::table('coupon_product_scopes')->insert(['new_coupon_id' => $couponId, 'scope_type' => 'all', ...$scope]);

        return $couponId;
    }

    private function useCoupon(int $couponId, int $contactId): void
    {
        DB::table('customer_coupon_logs')->insert(['new_coupon_id' => $couponId, 'contact_id' => $contactId, 'used_at' => now()]);
    }

    /**
     * @return array{code: string, discount_type: string, amount: float, min_purchase_amount: float|null}|null
     */
    private function couponOnProductPage(): ?array
    {
        $resource = new class
        {
            use ResolvesProductCoupon {
                resolveCoupon as public;
            }
        };

        return $resource->resolveCoupon((object) ['id' => self::PRODUCT_ID, 'brand_id' => null, 'category_id' => null]);
    }

    private function assertNoCouponShown(): void
    {
        $this->assertNull($this->couponOnProductPage());
        $this->assertNull(app(CouponRepository::class)->findBestPublicForPreOwned(self::PRE_OWNED_ID));
    }
}
