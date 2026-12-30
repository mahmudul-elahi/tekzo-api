<?php

namespace Tests\Feature;

use App\Models\Order\Order;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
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

    public function test_summary_promises_the_points_of_the_order_until_it_is_delivered(): void
    {
        $this->addLine(points: 100, quantity: 2);
        $this->addLine(points: 50, quantity: 1);
        $this->addLine(points: 30, quantity: 1, deletedAt: now()->toDateTimeString());

        $this->assertPoints(150, credited: false);
    }

    public function test_summary_gives_the_points_that_were_added_to_the_balance(): void
    {
        $this->addLine(points: 100, quantity: 2);
        DB::table('point_transactions')->insert(['contact_id' => $this->order->contact_id, 'order_id' => $this->order->id, 'type' => 'earn', 'points' => 80, 'balance_after' => 80]);

        $this->assertPoints(80, credited: true);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[TestWith([['status' => 3]], 'rejected order')]
    #[TestWith([['status' => 9]], 'returned order')]
    #[TestWith([['payment_method' => 'online', 'payment_status' => 5]], 'cancelled payment')]
    #[TestWith([['contact_id' => null]], 'no customer')]
    public function test_summary_promises_no_points(array $changes): void
    {
        $this->addLine(points: 100, quantity: 2);
        DB::table('orders')->where('id', $this->order->id)->update($changes);

        $this->assertPoints(0, credited: false);
    }

    private function addLine(int $points, int $quantity, ?string $deletedAt = null): void
    {
        DB::table('order_lists')->insert(['order_id' => $this->order->id, 'purchase_point' => $points, 'quantity' => $quantity, 'deleted_at' => $deletedAt]);
    }

    private function assertPoints(int $points, bool $credited): void
    {
        $this->getJson('/api/v1/customer/recent-order?invoice_number='.$this->order->invoice_number)
            ->assertOk()
            ->assertJsonPath('data.earned_points', $points)
            ->assertJsonPath('data.points_credited', $credited);
    }
}
