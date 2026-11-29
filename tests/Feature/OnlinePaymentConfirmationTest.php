<?php

namespace Tests\Feature;

use App\Jobs\Order\OrderConfirmJob;
use App\Services\Payment\Bkash\BkashOrderUpdater;
use App\Services\Payment\SslCommerz\SSLCommerzPaymentService;
use Illuminate\Support\Facades\Queue;
use ReflectionMethod;
use Tests\Concerns\BuildsGuestCheckoutSchema;
use Tests\TestCase;

class OnlinePaymentConfirmationTest extends TestCase
{
    use BuildsGuestCheckoutSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildGuestCheckoutSchema();
    }

    public function test_bkash_first_payment_queues_the_order_confirmation(): void
    {
        Queue::fake([OrderConfirmJob::class]);
        $order = $this->createGuestOrder(['payment_method' => 'bkash', 'paymentId' => 'PAY1']);

        app(BkashOrderUpdater::class)->markSuccess($order, ['amount' => 18970, 'trxID' => 'TRX1', 'paymentID' => 'PAY1']);

        Queue::assertPushed(OrderConfirmJob::class, 1);
    }

    public function test_bkash_later_payment_does_not_queue_another_confirmation(): void
    {
        Queue::fake([OrderConfirmJob::class]);
        $order = $this->createGuestOrder(['payment_method' => 'bkash', 'payable_amount' => 3000, 'due_amount' => 15970]);

        app(BkashOrderUpdater::class)->markSuccess($order, ['amount' => 15970, 'trxID' => 'TRX2', 'paymentID' => 'PAY2']);

        Queue::assertNotPushed(OrderConfirmJob::class);
    }

    public function test_sslcommerz_first_payment_queues_the_order_confirmation(): void
    {
        Queue::fake([OrderConfirmJob::class]);
        $order = $this->createGuestOrder(['transaction_id' => 'TRAN1']);

        (new ReflectionMethod(SSLCommerzPaymentService::class, 'markAsSuccess'))
            ->invoke(new SSLCommerzPaymentService, $order, ['tran_id' => 'TRAN1'], 18970.0);

        Queue::assertPushed(OrderConfirmJob::class, 1);
        $this->assertEquals(0, $order->fresh()->due_amount);
    }
}
