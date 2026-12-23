<?php

declare(strict_types=1);

namespace App\Services\Order;

use App\Enums\OnlinePaymentStatusEnum;
use App\Exceptions\GeneralException;
use App\Jobs\Order\OrderConfirmJob;
use App\Models\Order\Order;
use App\Services\Conversion\OrderConversionService;

/**
 * Answers a checkout that was sent again after its order had been created.
 */
class OrderReplayService
{
    public function __construct(
        private readonly OrderPaymentService $payments,
        private readonly CustomerOrderService $customerOrders,
        private readonly OrderConversionService $conversions,
    ) {}

    /**
     * The first answer when it still holds. Otherwise the order's own state decides: a paid order is
     * reported as placed, and an online payment that failed or never started is started again.
     *
     * @param  array<string, mixed>|null  $firstResponse  null when the first request failed after creating the order
     * @return array<string, mixed>
     *
     * @throws GeneralException when the order can no longer be paid
     */
    public function respond(Order $order, ?array $firstResponse): array
    {
        if ($order->payment_method === 'cod') {
            if ($firstResponse === null) {
                OrderConfirmJob::dispatch($order);
                $this->conversions->queuePurchase($order);
            }

            return $firstResponse ?? $this->placed($order);
        }

        $status = OnlinePaymentStatusEnum::tryFrom((int) $order->payment_status);

        if (in_array($status, [OnlinePaymentStatusEnum::Successful, OnlinePaymentStatusEnum::PartiallyPaid], true)) {
            return $this->placed($order);
        }

        if ($status === OnlinePaymentStatusEnum::Initiated && $firstResponse !== null) {
            return $firstResponse;
        }

        $this->customerOrders->ensureRepayable($order);

        $amount = $this->payments->retryAmount($order);

        return $order->payment_method === 'bkash'
            ? $this->payments->startBkash($order->id, $amount, $order->invoice_number)
            : $this->payments->startSslCommerz($order, $amount);
    }

    /**
     * @return array<string, mixed>
     */
    private function placed(Order $order): array
    {
        return [
            'message' => 'Checkout successful',
            'data' => [
                'invoice_number' => $order->invoice_number,
                'access_token' => $order->access_token,
                'grand_total' => $order->grand_total,
            ],
        ];
    }
}
