<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\StatusEnum;
use App\Jobs\Conversion\SendOrderConversionJob;
use App\Jobs\Order\OrderConfirmJob;
use App\Models\Order\Order;
use App\Models\Order\OrderConversion;
use App\Services\Conversion\OrderConversionService;
use App\Services\Payment\Bkash\BkashOrderUpdater;
use App\Services\Payment\SslCommerz\SSLCommerzPaymentService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use ReflectionMethod;
use Tests\Concerns\BuildsConversionSchema;
use Tests\Concerns\BuildsGuestCheckoutSchema;
use Tests\TestCase;

/**
 * Purchases and refunds reported to Meta, TikTok and Google Analytics.
 */
class OrderConversionTest extends TestCase
{
    use BuildsConversionSchema, BuildsGuestCheckoutSchema;

    private const string INVOICE = 'ORD-20261223-000001';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildGuestCheckoutSchema();
        $this->buildConversionSchema();
        $this->freezeSecond();

        Http::preventStrayRequests();
        Queue::fake([OrderConfirmJob::class]);
    }

    public function test_nothing_is_recorded_while_no_platform_has_keys(): void
    {
        $this->service()->queuePurchase($this->createPaidOrder());

        $this->assertSame(0, OrderConversion::count());
    }

    public function test_meta_receives_the_purchase_with_hashed_contact_details(): void
    {
        $this->enableMeta();
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);
        $order = $this->createPaidOrder();

        $this->service()->queuePurchase($order);

        Http::assertSent(function (Request $request) use ($order): bool {
            $event = $request['data'][0];

            $this->assertSame('https://graph.facebook.com/v25.0/PIXEL/events', $request->url());
            $this->assertSame('TEST1', $request['test_event_code']);
            $this->assertSame('Purchase', $event['event_name']);
            $this->assertSame('purchase.'.self::INVOICE, $event['event_id']);
            $this->assertSame($order->created_at->getTimestamp(), $event['event_time']);
            $this->assertSame('website', $event['action_source']);
            $this->assertSame(hash('sha256', '8801712345678'), $event['user_data']['ph']);
            $this->assertSame(hash('sha256', 'rahim@gmail.com'), $event['user_data']['em']);
            $this->assertSame(hash('sha256', 'coxsbazar'), $event['user_data']['ct']);
            $this->assertSame('fb.1.1.1', $event['user_data']['fbp']);
            $this->assertSame('103.4.5.6', $event['user_data']['client_ip_address']);
            $this->assertEquals(18070, $event['custom_data']['value']);
            $this->assertSame('BDT', $event['custom_data']['currency']);
            // 2 x 10,000 with 10% off: 9,000 paid per unit.
            $this->assertEquals([['id' => '1', 'quantity' => 2, 'item_price' => 9000]], $event['custom_data']['contents']);

            return true;
        });
        $this->assertDatabaseHas('order_conversions', [
            'order_id' => $order->id, 'invoice_number' => self::INVOICE, 'platform' => 'meta', 'status' => 'sent', 'attempts' => 1,
        ]);
    }

    public function test_tiktok_receives_the_same_event_id_and_a_phone_with_the_plus_sign(): void
    {
        $this->enableTikTok();
        Http::fake(['business-api.tiktok.com/*' => Http::response(['code' => 0, 'message' => 'OK'])]);

        $this->service()->queuePurchase($this->createPaidOrder());

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Access-Token', 'tt-token')
            && $request['event_source_id'] === 'TTPIXEL'
            && $request['data'][0]['event'] === 'PlaceAnOrder'
            && $request['data'][0]['event_id'] === 'purchase.'.self::INVOICE
            && $request['data'][0]['user']['phone'] === hash('sha256', '+8801712345678'));
        $this->assertDatabaseHas('order_conversions', ['platform' => 'tiktok', 'status' => 'sent']);
    }

    public function test_only_tiktok_is_reported_later_so_it_can_merge_the_browsers_copy(): void
    {
        Queue::fake();
        $this->enableMeta();
        $this->enableTikTok();

        $this->service()->queuePurchase($this->createPaidOrder());

        $delays = Queue::pushed(SendOrderConversionJob::class)
            ->mapWithKeys(fn (SendOrderConversionJob $job): array => [OrderConversion::findOrFail($job->conversionId)->platform => $job->delay]);
        $this->assertSame(['meta' => 0, 'tiktok' => 600], $delays->all());
    }

    public function test_an_error_tiktok_reports_with_status_200_is_not_counted_as_sent(): void
    {
        $this->enableTikTok();
        Http::fake(['*' => Http::response(['code' => 40001, 'message' => 'Invalid token'])]);

        $this->service()->queuePurchase($this->createPaidOrder());

        $conversion = OrderConversion::sole();
        $this->assertSame('pending', $conversion->status->value);
        $this->assertStringContainsString('Invalid token', $conversion->response);
    }

    public function test_a_purchase_is_reported_once_however_often_it_is_confirmed(): void
    {
        $this->enableMeta();
        Http::fake(['*' => Http::response(['events_received' => 1])]);
        $order = $this->createPaidOrder();

        $this->service()->queuePurchase($order);
        $this->service()->queuePurchase($order->fresh());

        Http::assertSentCount(1);
        $this->assertSame(1, OrderConversion::count());
    }

    public function test_a_customer_who_refused_tracking_is_not_reported_to_any_platform(): void
    {
        $this->enableMeta();
        $this->enableTikTok();
        $this->enableGoogleAnalytics();
        $order = $this->createPaidOrder(attribution: ['consent' => false]);

        $this->service()->queuePurchase($order);

        Http::assertNothingSent();

        foreach (['meta', 'tiktok', 'ga4'] as $platform) {
            $this->assertDatabaseHas('order_conversions', ['platform' => $platform, 'status' => 'skipped']);
        }
    }

    public function test_an_outage_is_retried_later_and_its_log_holds_no_secret(): void
    {
        Queue::fake();
        $this->enableGoogleAnalytics();
        Http::fake(['*' => Http::failedConnection('Timed out for https://www.google-analytics.com/mp/collect?api_secret=ga-secret')]);
        $this->service()->queuePurchase($this->createPaidOrder());
        $job = (new SendOrderConversionJob(OrderConversion::sole()->id))->withFakeQueueInteractions();

        app()->call([$job, 'handle']);

        $job->assertReleased(SendOrderConversionJob::RETRY_DELAYS[0]);
        $this->assertSame('No answer from the platform.', OrderConversion::sole()->response);
    }

    public function test_an_order_paid_after_a_week_is_dated_now_because_meta_refuses_older_events(): void
    {
        $this->enableMeta();
        Http::fake(['*' => Http::response(['events_received' => 1])]);

        $this->service()->queuePurchase($this->createPaidOrder(['created_at' => now()->subDays(8)]));

        Http::assertSent(fn (Request $request): bool => $request['data'][0]['event_time'] === now()->getTimestamp());
    }

    public function test_the_first_verified_online_payment_reports_the_purchase(): void
    {
        $this->enableMeta();
        Queue::fake();
        $bkashOrder = $this->createPaidOrder(['invoice_number' => 'BKASH', 'payment_method' => 'bkash', 'paymentId' => 'PAY1']);
        $cardOrder = $this->createPaidOrder(['invoice_number' => 'CARD', 'transaction_id' => 'TRAN1']);
        $partPaid = $this->createPaidOrder(['invoice_number' => 'LATER', 'payable_amount' => 3000, 'due_amount' => 15070]);

        app(BkashOrderUpdater::class)->markSuccess($bkashOrder, ['amount' => 18070, 'trxID' => 'TRX1', 'paymentID' => 'PAY1']);
        (new ReflectionMethod(SSLCommerzPaymentService::class, 'markAsSuccess'))
            ->invoke(new SSLCommerzPaymentService, $cardOrder, ['tran_id' => 'TRAN1'], 18070.0);
        app(BkashOrderUpdater::class)->markSuccess($partPaid, ['amount' => 15070, 'trxID' => 'TRX2', 'paymentID' => 'PAY2']);

        $this->assertSame(['purchase.BKASH', 'purchase.CARD'], OrderConversion::query()->orderBy('id')->pluck('event_id')->all());
        Queue::assertPushed(SendOrderConversionJob::class, 2);
    }

    public function test_a_cancelled_order_is_refunded_once_in_google_analytics(): void
    {
        $this->enableGoogleAnalytics();
        Http::fake(['*' => Http::response(status: 204)]);
        $cancelled = $this->createPaidOrder();
        $kept = $this->createPaidOrder(['invoice_number' => 'KEPT']);
        $this->service()->queuePurchase($cancelled);
        $this->service()->queuePurchase($kept);
        $cancelled->update(['status' => StatusEnum::Rejected->value]);

        $this->artisan('app:report-refunded-orders')->expectsOutput('Queued 1 refund(s)');
        $this->artisan('app:report-refunded-orders')->expectsOutput('Queued 0 refund(s)');

        $refunds = Http::recorded(fn (Request $request): bool => $request['events'][0]['name'] === 'refund')->values();
        $this->assertCount(1, $refunds);
        $this->assertSame(self::INVOICE, $refunds[0][0]['events'][0]['params']['transaction_id']);
        $this->assertDatabaseHas('order_conversions', ['event_id' => 'refund.'.self::INVOICE, 'status' => 'sent']);
    }

    public function test_an_order_google_analytics_never_counted_is_not_refunded(): void
    {
        $this->enableGoogleAnalytics();
        $this->createPaidOrder(['status' => StatusEnum::Return->value]);

        $this->artisan('app:report-refunded-orders')->expectsOutput('Queued 0 refund(s)');

        Http::assertNothingSent();
    }

    /**
     * An order of 2 units at 10,000 less 10%, plus 70 shipping.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $attribution
     */
    private function createPaidOrder(array $attributes = [], array $attribution = ['fbp' => 'fb.1.1.1', 'user_agent' => 'Mozilla/5.0', 'ip_address' => '103.4.5.6']): Order
    {
        $variant = $this->createPricedVariant(10000);
        $contactId = DB::table('contacts')->insertGetId(['name' => 'Rahim Uddin', 'email' => ' Rahim@Gmail.com', 'phone' => '01712-345678']);
        $districtId = DB::table('new_districts')->insertGetId(['name' => "Cox's Bazar"]);

        $order = $this->createGuestOrder(array_diff_key([
            'contact_id' => $contactId,
            'new_district_id' => $districtId,
            'invoice_number' => self::INVOICE,
            'grand_total' => 18070,
            'due_amount' => 18070,
            'shipping_charge' => 70,
            ...$attributes,
        ], ['created_at' => null]));

        if (isset($attributes['created_at'])) {
            $order->forceFill(['created_at' => $attributes['created_at']])->save();
        }

        DB::table('order_lists')->insert([
            'order_id' => $order->id,
            'product_id' => $variant['product_id'],
            'product_variant_id' => $variant['variant_id'],
            'product_price' => 10000,
            'quantity' => 2,
            'discount_type' => 'percent',
            'discount_amount' => 10,
        ]);
        $order->attribution()->create($attribution);

        return $order;
    }

    private function service(): OrderConversionService
    {
        return app(OrderConversionService::class);
    }

    private function enableMeta(): void
    {
        config(['conversions.meta.pixel_id' => 'PIXEL', 'conversions.meta.access_token' => 'meta-token', 'conversions.meta.test_event_code' => 'TEST1']);
    }

    private function enableTikTok(): void
    {
        config(['conversions.tiktok.pixel_code' => 'TTPIXEL', 'conversions.tiktok.access_token' => 'tt-token']);
    }

    private function enableGoogleAnalytics(): void
    {
        config(['conversions.ga4.measurement_id' => 'G-1', 'conversions.ga4.api_secret' => 'ga-secret']);
    }
}
