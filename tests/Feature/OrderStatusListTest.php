<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\OrderStatus;
use Tests\TestCase;

class OrderStatusListTest extends TestCase
{
    public function test_every_order_status_is_listed_with_its_label_and_place_in_the_flow(): void
    {
        $response = $this->getJson(route('api.order-statuses'));

        $response->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('data.0', ['id' => 2, 'key' => 'Pending', 'label' => 'Order placed', 'color' => 'warning', 'group' => 'active', 'is_final' => false, 'step' => 1])
            ->assertJsonPath('data.5', ['id' => 7, 'key' => 'Complete', 'label' => 'Delivered', 'color' => 'success', 'group' => 'completed', 'is_final' => true, 'step' => 6])
            ->assertJsonPath('data.6', ['id' => 14, 'key' => 'Hold', 'label' => 'On hold', 'color' => 'dark', 'group' => 'on_hold', 'is_final' => false, 'step' => null])
            ->assertJsonPath('data.7', ['id' => 3, 'key' => 'Rejected', 'label' => 'Cancelled', 'color' => 'danger', 'group' => 'cancelled', 'is_final' => true, 'step' => null])
            ->assertJsonPath('data.8', ['id' => 9, 'key' => 'Return', 'label' => 'Returned', 'color' => 'danger', 'group' => 'returned', 'is_final' => true, 'step' => null]);
    }

    public function test_a_status_code_the_api_does_not_know_is_reported_as_unknown(): void
    {
        $status = OrderStatus::format(99);

        $this->assertSame(['id' => 99, 'key' => 'unknown', 'label' => 'Unknown', 'color' => 'secondary', 'group' => 'active', 'is_final' => false, 'step' => null], $status);
    }
}
