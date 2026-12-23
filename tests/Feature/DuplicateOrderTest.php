<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OnlinePaymentStatusEnum;
use App\Http\Controllers\Api\V1\BuyNow\BuyNowController;
use App\Jobs\Order\OrderConfirmJob;
use App\Models\Order\Order;
use App\Models\Order\OrderAttempt;
use App\Services\Order\OrderPaymentService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsGuestCheckoutSchema;
use Tests\TestCase;

class DuplicateOrderTest extends TestCase
{
    use BuildsGuestCheckoutSchema;

    private const string URL = '/api/v1/customer/gust-buy-now';

    private const string KEY = '6f1c1d6e-2a55-4a43-9a7f-0f5f3c0b7a11';

    /** @var array{product_id: int, variant_id: int} */
    private array $variant;

    /** @var array{district_id: int, area_id: int} */
    private array $area;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildGuestCheckoutSchema();
        (require database_path('migrations/2026_12_24_080000_create_order_attempts_table.php'))->up();

        Queue::fake([OrderConfirmJob::class]);

        $this->variant = $this->createPricedVariant(10000);
        $this->area = $this->createDeliveryArea(70);
    }

    public function test_sending_an_order_again_returns_the_same_order(): void
    {
        $first = $this->order()->assertOk();
        $second = $this->order()->assertOk();

        $this->assertSame($first->json(), $second->json());
        $this->assertSame(1, Order::count());
        Queue::assertPushed(OrderConfirmJob::class, 1);
    }

    public function test_without_a_key_every_request_is_its_own_order(): void
    {
        $this->postJson(self::URL, $this->orderPayload())->assertOk();
        $this->postJson(self::URL, $this->orderPayload())->assertOk();

        $this->assertSame(2, Order::count());
        $this->assertSame(0, OrderAttempt::count());
    }

    public function test_a_new_key_places_a_second_order(): void
    {
        $this->order()->assertOk();
        $this->order(key: 'another-key')->assertOk();

        $this->assertSame(2, Order::count());
        $this->assertSame(2, OrderAttempt::query()->whereNotNull('order_id')->distinct()->count('order_id'));
    }

    public function test_returns_422_when_a_key_is_used_for_a_different_order(): void
    {
        $this->order()->assertOk();

        $this->order(['address' => 'House 2, Road 9'])->assertUnprocessable();

        $this->assertSame(1, Order::count());
    }

    public function test_different_tracking_data_is_still_the_same_order(): void
    {
        $first = $this->order(['tracking' => ['event_id' => 'first']])->assertOk();

        $this->order(['tracking' => ['event_id' => 'second']])->assertOk()->assertExactJson($first->json());

        $this->assertSame(1, Order::count());
    }

    public function test_a_refused_order_frees_the_key_for_the_corrected_one(): void
    {
        $this->order(['address' => ''])->assertUnprocessable()->assertJsonValidationErrors('address');

        $this->order()->assertOk();

        $this->assertSame(1, Order::count());
    }

    public function test_returns_409_while_the_first_request_is_still_running(): void
    {
        $this->order()->assertOk();
        OrderAttempt::query()->update(['order_id' => null, 'finished_at' => null, 'response' => null]);

        $this->order()->assertConflict();

        $this->assertSame(1, Order::count());
        $this->assertSame(1, OrderAttempt::count());
    }

    public function test_a_key_whose_request_crashed_works_again_after_two_minutes(): void
    {
        $this->order()->assertOk();
        OrderAttempt::query()->update(['finished_at' => null, 'response' => null]);
        $this->travel(121)->seconds();

        $this->order()->assertOk()->assertJsonPath('data.invoice_number', Order::sole()->invoice_number);

        $this->assertSame(1, Order::count());
    }

    public function test_an_open_online_payment_returns_the_same_payment_page(): void
    {
        $this->gatewayAnswers('https://pay.example/1');

        $this->order(['payment_method' => 'online'])->assertOk()->assertJsonPath('url', 'https://pay.example/1');
        $this->order(['payment_method' => 'online'])->assertOk()->assertJsonPath('url', 'https://pay.example/1');

        $this->assertSame(1, Order::count());
    }

    public function test_a_failed_online_payment_starts_again_for_the_same_order(): void
    {
        $this->gatewayAnswers('https://pay.example/1', 'https://pay.example/2');
        $this->order(['payment_method' => 'online'])->assertOk();
        Order::sole()->update(['payment_status' => OnlinePaymentStatusEnum::Failed->value]);

        $this->order(['payment_method' => 'online'])->assertOk()->assertJsonPath('url', 'https://pay.example/2');

        $this->assertSame(1, Order::count());
    }

    public function test_a_gateway_that_was_down_is_asked_again_for_the_same_order(): void
    {
        $this->partialMock(OrderPaymentService::class, function ($mock) {
            $mock->shouldReceive('startSslCommerz')->once()->andThrow(new \RuntimeException('Gateway down'));
            $mock->shouldReceive('startSslCommerz')->once()->andReturn(['message' => 'success', 'url' => 'https://pay.example/1']);
        });

        $this->order(['payment_method' => 'online'])->assertServerError();
        $this->order(['payment_method' => 'online'])->assertOk()->assertJsonPath('url', 'https://pay.example/1');

        $this->assertSame(1, Order::count());
    }

    public function test_a_paid_order_is_reported_as_placed_and_not_charged_again(): void
    {
        $this->gatewayAnswers('https://pay.example/1');
        $this->order(['payment_method' => 'online'])->assertOk();
        $order = Order::sole();
        $order->update(['payment_status' => OnlinePaymentStatusEnum::Successful->value]);

        $this->order(['payment_method' => 'online'])
            ->assertOk()
            ->assertJsonMissingPath('url')
            ->assertJsonPath('data.invoice_number', $order->invoice_number);
    }

    public function test_returns_422_for_a_key_that_is_too_long(): void
    {
        $this->order(key: str_repeat('a', 256))->assertUnprocessable();

        $this->assertSame(0, Order::count());
    }

    public function test_old_attempts_are_pruned_and_the_order_stays(): void
    {
        $this->order()->assertOk();
        $this->travel(3)->days();
        $this->order(key: 'another-key')->assertOk();

        $this->artisan('model:prune', ['--model' => [OrderAttempt::class]])->assertSuccessful();

        $this->assertSame(1, OrderAttempt::count());
        $this->assertSame(2, Order::count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function order(array $overrides = [], string $key = self::KEY): TestResponse
    {
        // What Octane does between two requests.
        $this->app->forgetScopedInstances();
        Route::getRoutes()->getByAction(BuyNowController::class.'@gustBuyNow')?->flushController();

        return $this->withHeader('Idempotency-Key', $key)->postJson(self::URL, $this->orderPayload($overrides));
    }

    private function gatewayAnswers(string ...$urls): void
    {
        $this->partialMock(OrderPaymentService::class, function ($mock) use ($urls) {
            $mock->shouldReceive('startSslCommerz')
                ->times(count($urls))
                ->andReturnUsing(function (Order $order) use (&$urls) {
                    $order->update(['payment_status' => OnlinePaymentStatusEnum::Initiated->value]);

                    return ['message' => 'success', 'url' => array_shift($urls)];
                });
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function orderPayload(array $overrides = []): array
    {
        return [
            'full_name' => 'Guest Buyer',
            'email' => 'guest.buyer@gmail.com',
            'phone' => '01712345678',
            'district_id' => $this->area['district_id'],
            'area_id' => $this->area['area_id'],
            'address' => 'House 1, Road 1',
            'payment_method' => 'cod',
            'is_agree' => 1,
            'carts' => [[
                'product_id' => $this->variant['product_id'],
                'product_variant_id' => $this->variant['variant_id'],
                'quantity' => 1,
            ]],
            ...$overrides,
        ];
    }
}
