<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\StatusEnum;
use App\Models\Contact\Contact;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrderDeliveryTrackingTest extends TestCase
{
    private Contact $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('password')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id');
            $table->string('invoice_number')->nullable();
            $table->unsignedTinyInteger('status')->default(2);
            $table->timestamps();
        });

        Schema::create('order_confirmations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('invoice_no')->nullable();
            $table->string('track_url')->nullable();
            $table->string('delivery_note')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('full_invoice_number')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('courier_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->string('provider');
            $table->string('consignment_id')->nullable();
            $table->string('tracking_code')->nullable();
            $table->string('status')->nullable();
            $table->json('raw_response')->nullable();
            $table->timestamps();
        });

        $this->customer = Contact::query()->create(['name' => 'Rahim', 'password' => 'secret-password']);
    }

    public function test_the_customer_sees_every_courier_step_of_their_order(): void
    {
        $this->signIn();
        $order = $this->orderBookedWith('pathao', [
            'data' => ['consignment_id' => 'DA1234', 'recipient_phone' => '01712345678'],
            'webhook_events' => [
                ['received_at' => '2026-11-27 10:00:00', 'payload' => ['event' => 'order.created']],
                ['received_at' => '2026-11-27 11:00:00', 'payload' => ['event' => 'order.updated']],
                ['received_at' => '2026-11-27 12:30:00', 'payload' => ['event' => 'order.at-the-sorting-hub']],
                ['received_at' => '2026-11-27 15:00:00', 'payload' => ['event' => 'order.in-transit']],
            ],
        ], status: 'In Transit', consignmentId: 'DA1234');

        $response = $this->getJson(route('customer.orders.tracking', $order));

        $response->assertOk()
            ->assertJsonPath('data.invoice_number', 'ORD-1')
            ->assertJsonPath('data.status.label', 'On the way')
            ->assertJsonPath('data.courier', [
                'provider' => 'pathao',
                'name' => 'Pathao',
                'consignment_id' => 'DA1234',
                'tracking_code' => null,
                'status' => 'In Transit',
                'status_label' => 'In transit',
            ])
            ->assertJsonPath('data.tracking_url', 'https://merchant.pathao.com/tracking?consignment_id=DA1234')
            ->assertJsonPath('data.steps', [
                ['status' => 'created', 'label' => 'Created', 'message' => null, 'at' => '2026-11-27T10:00:00+00:00'],
                ['status' => 'at-the-sorting-hub', 'label' => 'At the sorting hub', 'message' => null, 'at' => '2026-11-27T12:30:00+00:00'],
                ['status' => 'in-transit', 'label' => 'In transit', 'message' => null, 'at' => '2026-11-27T15:00:00+00:00'],
            ])
            ->assertJsonPath('data.last_updated_at', '2026-11-27T15:00:00+00:00')
            ->assertJsonPath('data.estimated_delivery_at', null)
            ->assertJsonPath('data.last_location', null)
            ->assertJsonMissingPath('data.courier.raw_response');
        $this->assertStringNotContainsString('01712345678', $response->getContent());
    }

    public function test_a_steadfast_parcel_uses_the_tracking_link_steadfast_sent(): void
    {
        $this->signIn();
        $order = $this->orderBookedWith('steadfast', [
            'consignment' => ['tracking_link' => 'https://steadfast.com.bd/tl/abc'],
            'webhook_events' => [
                ['received_at' => '2026-11-26 17:30:00', 'payload' => ['notification_type' => 'consignment_update']],
                ['received_at' => '2026-11-27 18:45:00', 'payload' => ['status' => 'delivered', 'tracking_message' => 'Consignment marked as delivered by rider.']],
            ],
        ], status: 'delivered');

        $response = $this->getJson(route('customer.orders.tracking', $order));

        $response->assertOk()
            ->assertJsonPath('data.tracking_url', 'https://steadfast.com.bd/tl/abc')
            ->assertJsonPath('data.steps', [
                ['status' => 'delivered', 'label' => 'Delivered', 'message' => 'Consignment marked as delivered by rider.', 'at' => '2026-11-27T18:45:00+00:00'],
            ]);
    }

    public function test_an_order_not_yet_sent_by_courier_has_no_steps(): void
    {
        $this->signIn();
        $order = DB::table('orders')->insertGetId(['contact_id' => $this->customer->id, 'invoice_number' => 'ORD-1', 'status' => StatusEnum::Confirmed->value]);
        DB::table('order_confirmations')->insert(['order_id' => $order, 'track_url' => 'https://courier.example.com/t/1', 'delivery_note' => 'Packed']);

        $response = $this->getJson(route('customer.orders.tracking', $order));

        $response->assertOk()
            ->assertJsonPath('data.status.label', 'Confirmed')
            ->assertJsonPath('data.courier', null)
            ->assertJsonPath('data.steps', [])
            ->assertJsonPath('data.tracking_url', 'https://courier.example.com/t/1')
            ->assertJsonPath('data.delivery_note', 'Packed');
    }

    public function test_a_customer_cannot_track_someone_elses_order(): void
    {
        $someoneElse = Contact::query()->create(['name' => 'Karim', 'password' => 'secret-password']);
        $order = DB::table('orders')->insertGetId(['contact_id' => $someoneElse->id, 'invoice_number' => 'ORD-9']);
        $this->signIn();

        $response = $this->getJson(route('customer.orders.tracking', $order));

        $response->assertNotFound();
    }

    public function test_a_guest_cannot_track_an_order(): void
    {
        $order = DB::table('orders')->insertGetId(['contact_id' => $this->customer->id, 'invoice_number' => 'ORD-1']);

        $response = $this->getJson(route('customer.orders.tracking', $order));

        $response->assertUnauthorized();
    }

    /**
     * @param  array<string, mixed>  $rawResponse
     */
    private function orderBookedWith(string $provider, array $rawResponse, string $status, ?string $consignmentId = null): int
    {
        $order = DB::table('orders')->insertGetId(['contact_id' => $this->customer->id, 'invoice_number' => 'ORD-1', 'status' => StatusEnum::OnWay->value]);
        DB::table('order_confirmations')->insert(['order_id' => $order, 'invoice_no' => 'PS-000100']);
        $sale = DB::table('sales')->insertGetId(['full_invoice_number' => 'PS-000100']);
        DB::table('courier_orders')->insert([
            'sale_id' => $sale,
            'provider' => $provider,
            'consignment_id' => $consignmentId,
            'status' => $status,
            'raw_response' => json_encode($rawResponse),
        ]);

        return $order;
    }

    private function signIn(): void
    {
        Sanctum::actingAs($this->customer, ['*'], 'sanctum');
        Sanctum::actingAs($this->customer, ['*'], 'customer');
    }
}
