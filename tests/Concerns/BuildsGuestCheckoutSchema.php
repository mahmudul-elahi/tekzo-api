<?php

namespace Tests\Concerns;

use App\Models\Order\Order;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The tables a guest order touches, with only the columns the code reads (the project's
 * migrations don't run on SQLite), plus helpers for the catalogue rows the tests price.
 */
trait BuildsGuestCheckoutSchema
{
    protected function buildGuestCheckoutSchema(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->nullable();
            $table->timestamps();
        });
        DB::table('tenants')->insert(['id' => 1, 'slug' => config('services.tenant_slug')]);

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name');
            $table->string('product_image')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->boolean('is_ecommerce')->default(true);
            $table->double('booking_amount')->default(0);
            $table->unsignedBigInteger('purchase_point')->default(0);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('sku')->nullable();
            $table->boolean('stock')->default(true);
            $table->boolean('is_prebook')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('variant_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_variant_id');
            $table->double('max_retail_price')->default(0);
            $table->double('discount_percent')->default(0);
            $table->double('discount_fixed')->default(0);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(true);
            $table->timestamp('start_at')->nullable();
            $table->timestamp('end_at')->nullable();
            $table->timestamps();
        });

        Schema::create('offer_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('offer_id')->nullable();
            $table->unsignedBigInteger('product_variant_id')->nullable();
            $table->string('discount_type')->nullable();
            $table->double('discount_amount')->default(0);
            $table->timestamps();
        });

        Schema::create('cares', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->double('value')->default(0);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('product_cares', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('care_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('new_districts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('new_district_id');
            $table->string('name');
            $table->double('shipping_charge')->nullable();
            $table->timestamps();
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password')->nullable();
            $table->string('status')->nullable();
            $table->string('type')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->unsignedBigInteger('shipping_address_id')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('payment_status')->nullable();
            $table->string('paymentId')->nullable();
            $table->string('transaction_id')->nullable();
            $table->unsignedBigInteger('new_district_id')->nullable();
            $table->unsignedBigInteger('area_id')->nullable();
            $table->text('address')->nullable();
            $table->double('total_booking_amount')->default(0);
            $table->double('sub_total')->default(0);
            $table->double('discount_total')->default(0);
            $table->double('payable_amount')->default(0);
            $table->double('due_amount')->default(0);
            $table->double('shipping_charge')->default(0);
            $table->string('coupon_code')->nullable();
            $table->double('grand_total')->default(0);
            $table->string('invoice_number')->nullable();
            $table->string('access_token', 64)->nullable();
            $table->text('customer_note')->nullable();
            $table->json('custom_value')->nullable();
            $table->json('additional_value')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        Schema::create('order_lists', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('product_variant_id')->nullable();
            $table->unsignedBigInteger('pre_owned_id')->nullable();
            $table->unsignedBigInteger('gift_product_variant_id')->nullable();
            $table->unsignedBigInteger('product_care_id')->nullable();
            $table->unsignedBigInteger('pre_owned_care_id')->nullable();
            $table->double('product_price')->default(0);
            $table->string('discount_type')->nullable();
            $table->double('discount_amount')->default(0);
            $table->unsignedInteger('purchase_point')->default(0);
            $table->string('quantity')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('point_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('type');
            $table->unsignedInteger('points');
            $table->unsignedBigInteger('balance_after');
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('new_coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('discount_type');
            $table->double('discount_value');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->double('min_purchase_amount')->nullable();
            $table->boolean('status')->default(true);
            $table->boolean('is_public')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('coupon_product_scopes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('new_coupon_id');
            $table->string('scope_type');
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('pre_owned_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('customer_coupon_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('new_coupon_id');
            $table->unsignedBigInteger('contact_id');
            $table->double('discount_amount')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('order_payment_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('payment_method')->nullable();
            $table->double('amount')->default(0);
            $table->string('transaction_id')->nullable();
            $table->unsignedTinyInteger('status')->nullable();
            $table->json('gateway_response')->nullable();
            $table->timestamps();
        });
    }

    /**
     * A signed-in customer's cart.
     */
    protected function buildCartSchema(): void
    {
        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->double('total_booking_amount')->default(0);
            $table->double('sub_total')->default(0);
            $table->double('grand_total')->default(0);
            $table->unsignedBigInteger('coupon_id')->nullable();
            $table->double('coupon_discount')->default(0);
            $table->timestamps();
        });

        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cart_id');
            $table->boolean('is_select')->default(true);
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('product_variant_id')->nullable();
            $table->unsignedBigInteger('pre_owned_id')->nullable();
            $table->unsignedBigInteger('gift_product_variant_id')->nullable();
            $table->unsignedBigInteger('product_care_id')->nullable();
            $table->unsignedBigInteger('pre_owned_care_id')->nullable();
            $table->json('attributes')->nullable();
            $table->double('booking_amount')->default(0);
            $table->double('unit_price')->default(0);
            $table->unsignedInteger('quantity')->default(1);
            $table->string('discount_type')->nullable();
            $table->double('discount_amount')->default(0);
            $table->timestamps();
        });
    }

    /**
     * A product with one in-stock variant at this price (and optional percent discount) in Dhaka's catalogue.
     *
     * @return array{product_id: int, variant_id: int}
     */
    protected function createPricedVariant(float $price, float $discountPercent = 0, float $bookingAmount = 0): array
    {
        $productId = DB::table('products')->insertGetId(['product_name' => 'Test Phone', 'booking_amount' => $bookingAmount]);
        $variantId = DB::table('product_variants')->insertGetId(['product_id' => $productId, 'stock' => true]);
        DB::table('variant_prices')->insert(['product_variant_id' => $variantId, 'max_retail_price' => $price, 'discount_percent' => $discountPercent]);

        return ['product_id' => $productId, 'variant_id' => $variantId];
    }

    /**
     * A product care plan charging this percent.
     */
    protected function createProductCare(float $percent): int
    {
        $careId = DB::table('cares')->insertGetId(['name' => 'Tekzo Care', 'value' => $percent]);

        return DB::table('product_cares')->insertGetId(['care_id' => $careId]);
    }

    /**
     * Dhaka with one area that charges this shipping fee.
     *
     * @return array{district_id: int, area_id: int}
     */
    protected function createDeliveryArea(float $shippingCharge): array
    {
        $districtId = DB::table('new_districts')->insertGetId(['name' => 'Dhaka']);
        $areaId = DB::table('areas')->insertGetId(['new_district_id' => $districtId, 'name' => 'Gulshan-2', 'shipping_charge' => $shippingCharge]);

        return ['district_id' => $districtId, 'area_id' => $areaId];
    }

    /**
     * An unpaid online order a guest placed, with its access token.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function createGuestOrder(array $attributes = []): Order
    {
        return Order::create([
            'payment_method' => 'online',
            'payment_status' => 4,
            'grand_total' => 18970,
            'due_amount' => 18970,
            'payable_amount' => 0,
            'status' => 2,
            ...$attributes,
        ]);
    }
}
