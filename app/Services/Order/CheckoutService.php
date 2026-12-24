<?php

namespace App\Services\Order;

use App\Enums\OnlinePaymentStatusEnum;
use App\Enums\StatusEnum;
use App\Exceptions\GeneralException;
use App\Models\Cart\Cart;
use App\Models\Order\Order;
use App\Models\PreOwned\PreOwned;
use App\Models\Product\Product;
use App\Repositories\Address\CustomerAddressRepository;
use App\Repositories\Cart\CartRepository;
use App\Repositories\Coupon\CouponRepository;
use App\Repositories\Order\OrderListRepository;
use App\Repositories\Order\OrderRepository;
use App\Services\Cart\CartService;
use App\Services\Shipping\ShippingChargeService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Turns a signed-in customer's cart into an order.
 */
class CheckoutService
{
    public function __construct(
        private readonly CartRepository $carts,
        private readonly CartService $cartService,
        private readonly CustomerAddressRepository $addresses,
        private readonly OrderRepository $orders,
        private readonly OrderListRepository $orderLists,
        private readonly CouponRepository $coupons,
        private readonly OrderAttemptService $attempts,
    ) {}

    /**
     * Recalculate the cart, create the order and its lines, empty the cart, and log the coupon use.
     * Returns null when the cart is empty.
     *
     * The order keeps a copy of the shipping address, so later edits to the saved address don't change it.
     * It goes to $recipient when given, otherwise to the saved address's recipient (null: the customer).
     *
     * @param  array{name: string, phone: string}|null  $recipient
     *
     * @throws GeneralException when the cart holds a product that is no longer sold online, or the order can't be created
     * @throws Throwable
     */
    public function placeOrder(mixed $customerId, mixed $shippingAddressId, string $paymentMethod, mixed $bookingAmountOnly, ?array $recipient = null): ?Order
    {
        $cart = $this->carts->findForCheckout($customerId);

        if (! $cart instanceof Cart || $cart->cartItems->isEmpty()) {
            return null;
        }

        $this->ensureSoldOnline($cart);

        $this->cartService->recalculate($cart);
        $cart->refresh()->load(['cartItems.product', 'cartItems.preOwned', 'coupon']);

        $shippingAddress = $this->addresses->findById($shippingAddressId);
        $shippingCharge = ShippingChargeService::resolveForArea(
            (int) $shippingAddress->new_district_id,
            (int) $shippingAddress->area_id
        );
        $grandTotal = $cart->grand_total + $shippingCharge;

        try {
            return DB::transaction(function () use ($customerId, $shippingAddress, $recipient, $paymentMethod, $bookingAmountOnly, $cart, $shippingCharge, $grandTotal) {
                $order = $this->orders->create([
                    'contact_id' => $customerId,
                    'shipping_address_id' => $shippingAddress->id,
                    'new_district_id' => $shippingAddress->new_district_id,
                    'area_id' => $shippingAddress->area_id,
                    'address' => $shippingAddress->street,
                    'recipient_name' => $recipient['name'] ?? $shippingAddress->recipient_name,
                    'recipient_phone' => $recipient['phone'] ?? $shippingAddress->recipient_phone,
                    'coupon_code' => $cart->coupon?->code,
                    'discount_total' => $cart->coupon_discount,
                    'total_booking_amount' => $bookingAmountOnly ? $cart->total_booking_amount : 0,
                    'sub_total' => $cart->sub_total,
                    'shipping_charge' => $shippingCharge,
                    'due_amount' => $grandTotal,
                    'payable_amount' => 0,
                    'grand_total' => $grandTotal,
                    'payment_method' => $paymentMethod,
                    'payment_status' => OnlinePaymentStatusEnum::Pending->value,
                    'status' => StatusEnum::Pending->value,
                ]);
                $this->attempts->link($order);

                foreach ($cart->cartItems as $item) {
                    $unitPrice = (float) ($item->unit_price ?? 0);

                    $this->orderLists->create([
                        'order_id' => $order->id,
                        'product_id' => $item->product_id,
                        'product_variant_id' => $item->product_variant_id,
                        'pre_owned_id' => $item->pre_owned_id,
                        'gift_product_variant_id' => $item->gift_product_variant_id,
                        'product_care_id' => $item->product_care_id,
                        'pre_owned_care_id' => $item->pre_owned_care_id,
                        'product_price' => $unitPrice,
                        'quantity' => $item->quantity,
                        'purchase_point' => $item->pre_owned_id
                            ? ($item->preOwned?->purchase_point ?? 0)
                            : (($item->product?->purchase_point ?? 0) * ($item->quantity ?? 0)),
                        'discount_type' => $item->discount_type,
                        'discount_amount' => $item->discount_amount,
                    ]);
                }

                $this->carts->deleteItems($cart->cartItems->pluck('id'));

                if ($cart->coupon_id) {
                    $this->coupons->logUsage($cart->coupon_id, $customerId);

                    $cart->update([
                        'coupon_id' => null,
                        'coupon_discount' => 0,
                    ]);
                }

                return $order;
            });
        } catch (\Exception $e) {
            if (app()->environment('production')) {
                throw new GeneralException('Checkout failed, please try again later', 500, $e);
            }
            throw new GeneralException($e->getMessage(), 500, $e);
        }
    }

    /**
     * Stop when the cart holds something that is no longer sold online.
     *
     * @throws GeneralException
     */
    private function ensureSoldOnline(Cart $cart): void
    {
        $item = $cart->cartItems->first(fn (Model $item): bool => ! $this->isSoldOnline($item));

        if ($item === null) {
            return;
        }

        $name = Product::query()
            ->withoutGlobalScopes(Product::AVAILABILITY_SCOPES)
            ->whereKey($item->getAttribute('product_id'))
            ->value('product_name') ?? 'A product in your cart';

        throw new GeneralException("{$name} is no longer available. Please remove it from your cart and try again.", 400);
    }

    /**
     * A used unit is for sale until it is sold, also when the new product is switched off.
     */
    private function isSoldOnline(Model $item): bool
    {
        if (! $item->getAttribute('pre_owned_id')) {
            // the relation leaves out products that are switched off for online sale or deleted
            return $item->getRelationValue('product') !== null;
        }

        $unit = $item->getRelationValue('preOwned');

        return $unit instanceof PreOwned
            && ! $unit->getAttribute('is_sold')
            && $unit->getRelationValue('product') !== null;
    }
}
