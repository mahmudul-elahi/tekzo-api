<?php

namespace Tests\Feature;

use App\Enums\StatusEnum;
use App\Models\Contact\Contact;
use App\Models\Order\Order;
use App\Services\Order\OrderPaymentService;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsGuestCheckoutSchema;
use Tests\TestCase;

class CustomerRepayTest extends TestCase
{
    use BuildsGuestCheckoutSchema;

    private Contact $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildGuestCheckoutSchema();

        $this->customer = Contact::query()->create(['name' => 'Rahim', 'password' => 'secret-password']);
        Sanctum::actingAs($this->customer, ['*'], 'sanctum');
        Sanctum::actingAs($this->customer, ['*'], 'customer');
    }

    public function test_starts_a_bkash_payment_for_the_due_amount_of_a_pending_order(): void
    {
        $order = $this->createCustomerOrder();
        $this->partialMock(OrderPaymentService::class, function ($mock) use ($order) {
            $mock->shouldReceive('startBkash')
                ->once()
                ->withArgs(fn (mixed $reference, mixed $amount) => $reference == $order->id && (float) $amount === 18970.0)
                ->andReturn(['bkashURL' => 'https://bkash.test/pay']);
        });

        $this->postJson(route('customer.orders.repay', $order->id), ['payment_method' => 'bkash', 'amount' => 18970])
            ->assertOk()
            ->assertJsonPath('bkashURL', 'https://bkash.test/pay');
    }

    public function test_returns_400_for_a_rejected_order(): void
    {
        $order = $this->createCustomerOrder(['status' => StatusEnum::Rejected->value]);

        $this->postJson(route('customer.orders.repay', $order->id), ['payment_method' => 'bkash', 'amount' => 18970])
            ->assertStatus(400)
            ->assertJsonPath('message', 'This order has been rejected or returned and can no longer be paid.');
    }

    public function test_returns_400_for_a_returned_order(): void
    {
        $order = $this->createCustomerOrder(['status' => StatusEnum::Return->value]);

        $this->postJson(route('customer.orders.repay', $order->id), ['payment_method' => 'online', 'amount' => 18970])
            ->assertStatus(400)
            ->assertJsonPath('message', 'This order has been rejected or returned and can no longer be paid.');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createCustomerOrder(array $attributes = []): Order
    {
        return $this->createGuestOrder(['contact_id' => $this->customer->id, ...$attributes]);
    }
}
