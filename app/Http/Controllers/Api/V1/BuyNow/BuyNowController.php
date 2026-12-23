<?php

namespace App\Http\Controllers\Api\V1\BuyNow;

use App\Exceptions\GeneralException;
use App\Http\Controllers\Controller;
use App\Http\Requests\BuyNow\GuestCouponCheckRequest;
use App\Http\Requests\BuyNow\GuestOrderRequest;
use App\Http\Requests\BuyNow\GuestRepayRequest;
use App\Jobs\Order\OrderConfirmJob;
use App\Services\Conversion\OrderAttributionService;
use App\Services\Conversion\OrderConversionService;
use App\Services\Order\GuestOrderService;
use App\Services\Order\OrderPaymentService;
use App\Services\Order\PaymentCallbackService;
use App\Services\Payment\Bkash\BkashService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class BuyNowController extends Controller
{
    public function __construct(
        private readonly GuestOrderService $guestOrderService,
        private readonly OrderPaymentService $paymentService,
        private readonly PaymentCallbackService $callbackService,
        private readonly OrderAttributionService $attributions,
        private readonly OrderConversionService $conversions,
    ) {}

    /**
     * Place a guest order. Online and bKash orders return the gateway session;
     * COD orders queue the confirmation and return the invoice number and the
     * order's access token (needed to view the order summary and invoice).
     * The amount charged online is the booking amount only when the order has one,
     * otherwise the full total (a booking request with nothing to book never charges 0).
     *
     * @throws GeneralException|Throwable
     */
    public function gustBuyNow(GuestOrderRequest $request): mixed
    {
        $order = $this->guestOrderService->placeOrder($request->validated());
        $this->attributions->remember($order, $request);

        $amount = $this->paymentService->checkoutAmount($order);

        if ($request->payment_method === 'online') {
            return $this->paymentService->startSslCommerz($order, $amount);
        }

        if ($request->payment_method === 'bkash') {
            return $this->paymentService->startBkash($order->id, $amount, $order->invoice_number);
        }

        OrderConfirmJob::dispatch($order);
        $this->conversions->queuePurchase($order);

        return responseMessage(message: 'Congratulations! You have successfully placed your order', data: [
            'invoice_number' => $order->invoice_number,
            'access_token' => $order->access_token,
            'grand_total' => $order->grand_total,
        ]);
    }

    /**
     * Start a new online/bKash payment for a guest order whose payment failed or was cancelled.
     * The guest proves it's their order with the access token from the order result link.
     *
     * @throws GeneralException|Throwable
     */
    public function gustRepay(GuestRepayRequest $request): mixed
    {
        $order = $this->guestOrderService->findRepayable($request->validated('invoice_number'), $request->validated('token'));

        $amount = $this->paymentService->retryAmount($order);

        if ($request->validated('payment_method') === 'online') {
            return $this->paymentService->startSslCommerz($order, $amount);
        }

        return $this->paymentService->startBkash($order->id, $amount, $order->invoice_number);
    }

    /**
     * @throws GeneralException
     */
    public function checkCoupon(GuestCouponCheckRequest $request): JsonResponse
    {
        return successResponse($this->guestOrderService->quoteCoupon(
            $request->coupon_code,
            $request->validated('carts'),
            $request->validated('email'),
            $request->validated('phone'),
        ));
    }

    public function success(Request $request): RedirectResponse
    {
        return redirect()->intended($this->callbackService->successRedirect($request->tran_id));
    }

    public function cancel(Request $request): RedirectResponse
    {
        return redirect()->intended($this->callbackService->cancel($request->input('tran_id')));
    }

    public function failed(Request $request): RedirectResponse
    {
        return redirect()->intended($this->callbackService->fail($request->input('tran_id')));
    }

    /**
     * @throws Throwable
     */
    public function bkashCallback(Request $request): mixed
    {
        return BkashService::make()->callback($request);
    }
}
