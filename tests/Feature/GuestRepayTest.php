<?php

namespace Tests\Feature;

use App\Enums\OnlinePaymentStatusEnum;
use App\Services\Order\OrderPaymentService;
use Tests\Concerns\BuildsGuestCheckoutSchema;
use Tests\TestCase;

class GuestRepayTest extends TestCase
{
    use BuildsGuestCheckoutSchema;

    private const string URL = '/api/v1/customer/gust-repay';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildGuestCheckoutSchema();
    }

    public function test_starts_a_new_bkash_payment_for_the_booking_amount_when_nothing_is_paid(): void
    {
        $order = $this->createGuestOrder(['total_booking_amount' => 3000]);
        $this->partialMock(OrderPaymentService::class, function ($mock) use ($order) {
            $mock->shouldReceive('startBkash')
                ->once()
                ->withArgs(fn (mixed $reference, mixed $amount, mixed $invoice) => $reference == $order->id && (float) $amount === 3000.0 && $invoice === $order->invoice_number)
                ->andReturn(['bkashURL' => 'https://bkash.test/pay']);
        });

        $response = $this->postJson(self::URL, ['invoice_number' => $order->invoice_number, 'token' => $order->access_token, 'payment_method' => 'bkash']);

        $response->assertOk()->assertJsonPath('bkashURL', 'https://bkash.test/pay');
    }

    public function test_charges_the_remaining_due_after_a_partial_payment(): void
    {
        $order = $this->createGuestOrder(['total_booking_amount' => 3000, 'payable_amount' => 3000, 'due_amount' => 15970, 'payment_status' => OnlinePaymentStatusEnum::PartiallyPaid->value]);
        $this->partialMock(OrderPaymentService::class, function ($mock) {
            $mock->shouldReceive('startSslCommerz')->once()->withArgs(fn ($order, mixed $amount) => (float) $amount === 15970.0)->andReturn(['status' => 'SUCCESS']);
        });

        $this->postJson(self::URL, ['invoice_number' => $order->invoice_number, 'token' => $order->access_token, 'payment_method' => 'online'])
            ->assertOk();
    }

    public function test_returns_404_with_a_wrong_token(): void
    {
        $order = $this->createGuestOrder();

        $this->postJson(self::URL, ['invoice_number' => $order->invoice_number, 'token' => 'wrong', 'payment_method' => 'bkash'])
            ->assertNotFound()
            ->assertJsonPath('message', 'Order not found');
    }

    public function test_returns_400_for_a_cash_on_delivery_order(): void
    {
        $order = $this->createGuestOrder(['payment_method' => 'cod']);

        $this->postJson(self::URL, ['invoice_number' => $order->invoice_number, 'token' => $order->access_token, 'payment_method' => 'bkash'])
            ->assertStatus(400)
            ->assertJsonPath('message', 'Cash on delivery orders are paid on delivery.');
    }

    public function test_returns_400_for_an_order_that_is_already_paid(): void
    {
        $order = $this->createGuestOrder(['payment_status' => OnlinePaymentStatusEnum::Successful->value, 'payable_amount' => 18970, 'due_amount' => 0]);

        $this->postJson(self::URL, ['invoice_number' => $order->invoice_number, 'token' => $order->access_token, 'payment_method' => 'online'])
            ->assertStatus(400)
            ->assertJsonPath('message', 'Order has already been paid successfully.');
    }

    public function test_returns_422_for_an_unsupported_payment_method(): void
    {
        $order = $this->createGuestOrder();

        $this->postJson(self::URL, ['invoice_number' => $order->invoice_number, 'token' => $order->access_token, 'payment_method' => 'cod'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment_method']);
    }
}
