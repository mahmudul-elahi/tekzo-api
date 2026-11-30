<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * The POS writes order statuses the storefront must show: 13 = Confirmed, 14 = Hold.
 */
class OrderStatusFromPosTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->string('invoice_number');
            $table->unsignedTinyInteger('status');
            $table->timestamps();
        });
    }

    #[TestWith([13, 'Confirmed', 'info'])]
    #[TestWith([14, 'Hold', 'dark'])]
    #[TestWith([12, 'Expired', 'danger'])]
    public function test_an_order_with_a_status_set_by_the_pos_can_be_tracked(int $status, string $name, string $color): void
    {
        DB::table('orders')->insert(['invoice_number' => 'ORD-1', 'status' => $status]);

        $response = $this->postJson(route('api.order-tracking'), ['order_number' => 'ORD-1']);

        $response->assertOk()
            ->assertJsonPath('data.status', ['name' => $name, 'color' => $color]);
    }

    public function test_an_order_with_a_status_the_api_does_not_know_is_shown_as_unknown(): void
    {
        DB::table('orders')->insert(['invoice_number' => 'ORD-1', 'status' => 99]);

        $response = $this->postJson(route('api.order-tracking'), ['order_number' => 'ORD-1']);

        $response->assertOk()
            ->assertJsonPath('data.status', ['name' => 'Unknown', 'color' => 'secondary']);
    }
}
