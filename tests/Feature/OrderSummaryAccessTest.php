<?php

namespace Tests\Feature;

use App\Models\Order\Order;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsGuestCheckoutSchema;
use Tests\TestCase;

class OrderSummaryAccessTest extends TestCase
{
    use BuildsGuestCheckoutSchema;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildGuestCheckoutSchema();

        $area = $this->createDeliveryArea(70);
        $contactId = DB::table('contacts')->insertGetId(['name' => 'Guest Buyer', 'email' => 'guest.buyer@gmail.com', 'phone' => '01712345678']);
        $this->order = $this->createGuestOrder([
            'contact_id' => $contactId,
            'new_district_id' => $area['district_id'],
            'area_id' => $area['area_id'],
            'address' => 'House 1, Road 1',
            'payment_status' => 1,
            'transaction_id' => 'TRAN_SECRET',
        ]);
    }

    public function test_summary_without_the_token_has_no_customer_details(): void
    {
        $response = $this->getJson('/api/v1/customer/recent-order?invoice_number='.$this->order->invoice_number);

        $response->assertOk()
            ->assertJsonPath('data.invoice_number', $this->order->invoice_number)
            ->assertJsonPath('data.payment_status.status', 'Initiated')
            ->assertJsonMissingPath('data.contact')
            ->assertJsonMissingPath('data.address')
            ->assertJsonMissingPath('data.transaction_id')
            ->assertJsonMissingPath('data.access_token');
        $this->assertStringNotContainsString('01712345678', $response->getContent());
    }

    public function test_summary_with_the_token_includes_the_customer_details(): void
    {
        $response = $this->getJson('/api/v1/customer/recent-order?invoice_number='.$this->order->invoice_number.'&token='.$this->order->access_token);

        $response->assertOk()
            ->assertJsonPath('data.contact.name', 'Guest Buyer')
            ->assertJsonPath('data.contact.phone', '01712345678')
            ->assertJsonPath('data.address', 'House 1, Road 1')
            ->assertJsonPath('data.district.name', 'Dhaka')
            ->assertJsonPath('data.order_count', 1)
            ->assertJsonMissingPath('data.transaction_id');
    }

    public function test_invoice_download_returns_404_without_the_token(): void
    {
        $this->getJson('/api/v1/customer/invoice-download?invoice_number='.$this->order->invoice_number)
            ->assertNotFound()
            ->assertJsonPath('message', 'Order not found for the provided invoice number');
    }

    public function test_invoice_download_returns_404_with_a_wrong_token(): void
    {
        $this->getJson('/api/v1/customer/invoice-download?invoice_number='.$this->order->invoice_number.'&token=not-the-right-token')
            ->assertNotFound();
    }
}
