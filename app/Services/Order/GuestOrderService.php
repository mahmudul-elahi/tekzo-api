<?php

namespace App\Services\Order;

use App\Enums\OnlinePaymentStatusEnum;
use App\Enums\StatusEnum;
use App\Exceptions\GeneralException;
use App\Mail\Customer\GuestAccountCreatedMail;
use App\Models\Contact\Contact;
use App\Models\Order\Order;
use App\Models\PreOwned\PreOwned;
use App\Models\Product\Product;
use App\Models\Product\ProductVariant;
use App\Repositories\Care\CareRepository;
use App\Repositories\Coupon\CouponRepository;
use App\Repositories\Customer\ContactRepository;
use App\Repositories\Order\OrderListRepository;
use App\Repositories\Order\OrderRepository;
use App\Repositories\PreOwned\PreOwnedRepository;
use App\Repositories\Product\ProductRepository;
use App\Repositories\Product\ProductVariantRepository;
use App\Services\Cart\CartService;
use App\Services\Coupon\CouponService;
use App\Services\Shipping\ShippingChargeService;
use App\Support\VariantDiscount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Buy now" orders placed by guests, priced from the submitted cart lines.
 */
class GuestOrderService
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly ProductVariantRepository $variants,
        private readonly PreOwnedRepository $preOwneds,
        private readonly CareRepository $cares,
        private readonly ContactRepository $contacts,
        private readonly OrderRepository $orders,
        private readonly OrderListRepository $orderLists,
        private readonly CouponRepository $coupons,
        private readonly CouponService $couponService,
        private readonly CustomerOrderService $customerOrders,
        private readonly OrderAttemptService $attempts,
    ) {}

    /**
     * The order a guest wants to pay again, identified by its invoice number and access token.
     * Only an online/bKash order that is still pending and not yet fully paid qualifies.
     *
     * @throws GeneralException 404 for an unknown invoice or a wrong token, 400 when it can't be paid again
     */
    public function findRepayable(string $invoiceNumber, string $token): Order
    {
        $order = $this->orders->findByInvoiceNumber($invoiceNumber);

        if (! $order instanceof Order || ! $order->hasAccessToken($token)) {
            throw new GeneralException('Order not found', 404);
        }

        if ($order->payment_method === 'cod') {
            throw new GeneralException('Cash on delivery orders are paid on delivery.', 400);
        }

        if ((int) $order->status !== StatusEnum::Pending->value) {
            throw new GeneralException('This order can no longer be paid online.', 400);
        }

        $this->customerOrders->ensureRepayable($order);

        return $order;
    }

    /**
     * Price the lines, apply an optional coupon, find or create the guest contact, and create the order.
     *
     * @param  array<string, mixed>  $input  validated request data
     *
     * @throws GeneralException any failure, re-thrown with status 500
     * @throws Throwable
     */
    public function placeOrder(array $input): Order
    {
        try {
            return DB::transaction(function () use ($input) {
                [$cartItems, $subTotal, $totalBookingAmount] = $this->priceLines($input['carts'], (bool) ($input['booking_amount_only'] ?? null));

                $couponCode = null;
                $couponDiscount = 0.0;
                $appliedCoupon = null;

                if (filled($input['coupon_code'] ?? null)) {
                    [$appliedCoupon, $couponCode, $couponDiscount] = $this->couponService->discountForGuestLines(
                        $input['coupon_code'], $cartItems, $subTotal, $input['email'] ?? null, $input['phone'] ?? null,
                    );
                }

                $shippingCharge = ShippingChargeService::resolveForArea((int) $input['district_id'], (int) $input['area_id']);
                $grandTotal = max($subTotal - $couponDiscount, 0) + $shippingCharge;

                $contact = $this->findOrCreateCustomer($input);

                $order = $this->orders->create([
                    'contact_id' => $contact->id,
                    'payment_method' => $input['payment_method'],
                    'payment_status' => OnlinePaymentStatusEnum::Pending->value,
                    'new_district_id' => $input['district_id'],
                    'area_id' => $input['area_id'],
                    'address' => $input['address'],
                    'total_booking_amount' => (float) $totalBookingAmount,
                    'sub_total' => (float) $subTotal,
                    'shipping_charge' => $shippingCharge,
                    'coupon_code' => $couponCode,
                    'discount_total' => (float) $couponDiscount,
                    'grand_total' => (float) $grandTotal,
                    'due_amount' => (float) $grandTotal,
                    'payable_amount' => 0,
                    'status' => StatusEnum::Pending->value,
                    'customer_note' => $input['note'] ?? null,
                    'custom_value' => json_encode([
                        'customer_name' => $input['full_name'],
                    ]),
                ]);
                $this->attempts->link($order);

                $this->orderLists->insert(array_map(fn ($item) => array_merge($item, ['order_id' => $order->id]), $cartItems));

                if ($appliedCoupon) {
                    $this->coupons->logUsage($appliedCoupon->id, $contact->id);
                }

                return $order;
            });
        } catch (GeneralException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new GeneralException(app()->isProduction()
                ? 'Failed to place order. Please try again later.'
                : $e->getMessage(), 500, $e);
        }
    }

    /**
     * Price the lines without booking amounts and quote a coupon for them, with the same rules
     * the order applies (shipping is not included; the order adds it after the discount).
     *
     * @param  array<int, array<string, mixed>>  $carts
     * @return array{coupon_code: string, sub_total: float, discount_amount: float, grand_total: float}
     *
     * @throws GeneralException when a line can't be priced or the coupon doesn't apply
     */
    public function quoteCoupon(mixed $code, array $carts, ?string $email = null, ?string $phone = null): array
    {
        [$cartItems, $subTotal] = $this->priceLines($carts, false);

        [, $couponCode, $couponDiscount] = $this->couponService->discountForGuestLines($code, $cartItems, $subTotal, $email, $phone);

        return [
            'coupon_code' => $couponCode,
            'sub_total' => $subTotal,
            'discount_amount' => $couponDiscount,
            'grand_total' => max($subTotal - $couponDiscount, 0),
        ];
    }

    /**
     * Build order line rows and the totals, priced the way the signed-in cart is
     * (CartService::recalculate): each line is unit price x quantity less its own discount,
     * plus Tekzo Care charged on the regular price before that discount. The sub total is the sum of those
     * lines, so it already reflects item discounts. Booking amounts are only added when requested.
     *
     * @param  array<int, array<string, mixed>>  $carts
     * @return array{0: array<int, array<string, mixed>>, 1: float, 2: float}
     *
     * @throws GeneralException when a line is sold, out of stock, missing, or over the quantity limit
     */
    private function priceLines(array $carts, bool $bookingAmount): array
    {
        $subTotal = 0.0;
        $cartItems = [];
        $totalBookingAmount = 0.0;

        foreach ($carts as $cart) {
            $quantity = (int) $cart['quantity'];

            if (! empty($cart['pre_owned_id'])) {
                if ($quantity > 1) {
                    throw new GeneralException('Pre-owned device quantity must be 1', 400);
                }

                $usedDevice = $this->preOwneds->findUnsoldForUpdate($cart['pre_owned_id'], $cart['product_variant_id']);

                if (! $usedDevice instanceof PreOwned) {
                    throw new GeneralException('This device is already sold', 400);
                }

                $unitPrice = (float) $usedDevice->price;
                $carePercent = empty($cart['care_id']) ? 0.0 : (float) ($this->cares->findPreOwnedCare($cart['care_id'])?->care?->value ?? 0);

                $subTotal += $this->lineTotal($unitPrice, 1, $usedDevice->discount_type, $usedDevice->discount_amount, $carePercent);
                $totalBookingAmount += $bookingAmount ? (float) ($usedDevice->booking_amount ?? 0) : 0;

                $cartItems[] = [
                    'product_id' => $usedDevice->product_id,
                    'product_variant_id' => $usedDevice->product_variant_id,
                    'pre_owned_id' => $usedDevice->id,
                    'product_price' => $unitPrice,
                    'gift_product_variant_id' => $cart['gift_id'] ?? null,
                    'product_care_id' => null,
                    'pre_owned_care_id' => $cart['care_id'] ?? null,
                    'discount_type' => $usedDevice->discount_type,
                    'discount_amount' => $usedDevice->discount_amount ?? 0,
                    'purchase_point' => $usedDevice->purchase_point ?? 0,
                    'quantity' => 1,
                ];

                continue;
            }

            if ($quantity > CartService::MAX_QUANTITY) {
                throw new GeneralException('Max quantity is '.CartService::MAX_QUANTITY, 400);
            }

            $product = $this->products->findById($cart['product_id']);

            if (! $product instanceof Product) {
                throw new GeneralException('Product not found', 400);
            }

            $variant = $this->variants->findPricedForUpdate($cart['product_variant_id']);

            if (! $variant instanceof ProductVariant) {
                throw new GeneralException('Variant not found', 400);
            }

            if (! $variant->stock && ! $variant->is_prebook) {
                throw new GeneralException('Stock not available', 400);
            }

            $unitPrice = (float) ($variant->price?->max_retail_price ?? 0);
            $offer = VariantDiscount::forVariant($variant);
            $carePercent = empty($cart['care_id']) ? 0.0 : (float) ($this->cares->findProductCare($cart['care_id'])?->care?->value ?? 0);

            $subTotal += $this->lineTotal($unitPrice, $quantity, $offer['discount_type'] ?? null, $offer['discount_amount'] ?? 0, $carePercent);
            $totalBookingAmount += $bookingAmount ? (float) $product->booking_amount * $quantity : 0;

            $cartItems[] = [
                'product_id' => $product->id,
                'product_variant_id' => $variant->id,
                'pre_owned_id' => null,
                'gift_product_variant_id' => $cart['gift_id'] ?? null,
                'product_care_id' => $cart['care_id'] ?? null,
                'pre_owned_care_id' => null,
                'product_price' => $unitPrice,
                'discount_type' => $offer['discount_type'] ?? null,
                'discount_amount' => $offer['discount_amount'] ?? 0,
                'purchase_point' => $product->purchase_point ? $product->purchase_point * $quantity : 0,
                'quantity' => $quantity,
            ];
        }

        return [$cartItems, round($subTotal, 2), round($totalBookingAmount, 2)];
    }

    /**
     * One line's total, as CartService::recalculate prices it: unit price x quantity, less a
     * percent discount or a fixed per-unit discount, plus care on the regular price, as the
     * product page shows it.
     */
    private function lineTotal(float $unitPrice, int $quantity, mixed $discountType, mixed $discountAmount, float $carePercent): float
    {
        $grossPrice = $unitPrice * $quantity;
        $price = $grossPrice;

        if ($discountType === 'percent') {
            $price -= ($grossPrice * (float) $discountAmount) / 100;
        } elseif ($discountType === 'fixed') {
            $price -= (float) $discountAmount * $quantity;
        }

        $careCharge = $carePercent > 0 ? ($grossPrice * $carePercent) / 100 : 0.0;

        return max($price, 0) + $careCharge;
    }

    /**
     * The customer the order belongs to, matched by email. A registered customer keeps their
     * account (the order shows in their dashboard). Otherwise the guest gets an account: an
     * earlier guest contact with this email is given a password, or a new account is created,
     * and the login details are emailed once the order is saved.
     *
     * @param  array<string, mixed>  $input
     */
    private function findOrCreateCustomer(array $input): Contact
    {
        $registered = $this->contacts->findRegisteredByEmail($input['email']);

        if ($registered instanceof Contact) {
            return $registered;
        }

        $password = Str::password(10, symbols: false);
        $account = [
            'password' => Hash::make($password),
            'status' => 'active',
            'type' => 'consumer',
        ];

        $guest = $this->contacts->findGuestByEmail($input['email']);

        if ($guest instanceof Contact) {
            $guest->update($account);
            $contact = $guest;
        } else {
            $contact = $this->contacts->create([
                'name' => $input['full_name'],
                'email' => $input['email'],
                'phone' => $input['phone'],
                ...$account,
            ]);
        }

        Mail::to($contact->email)->queue(
            (new GuestAccountCreatedMail($contact->name ?: $input['full_name'], $contact->email, $password))->afterCommit()
        );

        return $contact;
    }
}
