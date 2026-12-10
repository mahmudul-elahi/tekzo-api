<?php

namespace Tests\Unit\Models\Order;

use App\Models\Care\Care;
use App\Models\Care\ProductCare;
use App\Models\Order\OrderList;
use PHPUnit\Framework\TestCase;

class OrderListTest extends TestCase
{
    public function test_percent_discount_is_a_percent_of_the_line_price(): void
    {
        $line = new OrderList(['product_price' => 10000, 'quantity' => 2, 'discount_type' => 'percent', 'discount_amount' => 10]);

        $this->assertSame(2000.0, $line->discountValue());
        $this->assertSame(18000.0, $line->netPrice());
    }

    public function test_fixed_discount_applies_per_unit(): void
    {
        $line = new OrderList(['product_price' => 20000, 'quantity' => 3, 'discount_type' => 'fixed', 'discount_amount' => 500]);

        $this->assertSame(1500.0, $line->discountValue());
        $this->assertSame(58500.0, $line->netPrice());
    }

    public function test_care_is_charged_on_the_regular_line_price_before_discount(): void
    {
        $line = new OrderList(['product_price' => 10000, 'quantity' => 2, 'discount_type' => 'percent', 'discount_amount' => 10]);
        $care = new Care;
        $care->value = 5;
        $line->setRelation('productCare', (new ProductCare)->setRelation('care', $care));

        $this->assertSame(1000.0, $line->careCharge());
    }
}
