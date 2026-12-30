<?php

namespace App\Services\Invoice;

use App\Enums\OnlinePaymentStatusEnum;
use App\Enums\StatusEnum;
use App\Models\Order\Order;
use App\Models\Point\PointTransaction;
use App\Repositories\Order\OrderRepository;
use App\Support\OrderPaymentStatus;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Milon\Barcode\DNS1D;

class InvoiceService
{
    public function __construct(private readonly OrderRepository $orders) {}

    public function findOrder(mixed $invoiceNumber): ?Order
    {
        return $this->orders->findByInvoiceNumber($invoiceNumber);
    }

    /**
     * The A4 invoice PDF, with line totals, care charges, points and a barcode of the invoice number.
     * Used for the invoice download and the order confirmation email.
     */
    public function pdf(Order $order): DomPdf
    {
        $order->load([
            'contact:id,name,phone,email',
            'shippingAddress',
            'area',
            'orderLists' => function ($query) {
                $query->with([
                    'preOwned.attributes.attributeValue',
                    // without scopes: an ordered product may since be deleted or switched off for online sale
                    'product' => fn ($query) => $query->withoutGlobalScopes()->select('id', 'product_name', 'product_image', 'warranty_day', 'purchase_point'),
                    'variant.attributeValues',
                    'variant.attributeValues.attribute',
                    'giftProductVariant' => function ($query) {
                        $query->with([
                            'product' => fn ($query) => $query->withoutGlobalScopes()->select('id', 'product_name', 'product_image'),
                            'productVariant.attributeValues',
                        ]);
                    },
                    'productCare' => function ($query) {
                        $query->with('care:id,name,value');
                    },
                    'preOwnedCare' => function ($query) {
                        $query->with('care:id,name,value');
                    },

                ])
                    ->withCount('giftProductVariant as total_gift_quantity');
            },
        ]);

        $totalDiscount = $order->orderLists->sum(fn ($item) => $item->discountValue());

        $totalUnitPrice = $order->orderLists->sum(fn ($item) => $item->product_price * $item->quantity);

        $totalCareCharge = $order->orderLists->sum(fn ($item) => $item->careCharge());

        $totalPurchasePoint = $order->orderLists->sum(fn ($item) => $item->purchase_point ?? 0);

        $data = [
            'taka' => public_path('asset/taka.png'),
            'fontBangla' => storage_path('fonts/NotoSansBengali-Regular.ttf'),
            'barcode' => 'data:image/png;base64,'.(new DNS1D)->getBarcodePNG($order->invoice_number, 'C128'),
            'totalUnitPrice' => $totalUnitPrice,
            'totalCareCharge' => $totalCareCharge,
            'totalPurchasePoint' => $totalPurchasePoint,
            'order' => $order,
            'customer' => $order->contact,
            'items' => $order->orderLists,
            'logo' => public_path('asset/tekzo-logo.png'),
            'totalDiscount' => $totalDiscount,
        ];

        return Pdf::loadView('order.order_invoice', $data)
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', true);
    }

    /**
     * The order result page's view of an order: invoice, totals, payment method and status,
     * and each line's product, variant, quantity and price. Customer details (name, phone,
     * addresses and how many orders they have placed) are added only for a caller holding the
     * order's access token, because invoice numbers are guessable. Gateway payloads and
     * transaction ids are never included.
     *
     * @return array<string, mixed>
     */
    public function summary(Order $order, bool $includeCustomer): array
    {
        $order->load([
            'orderLists' => function ($query) {
                $query->with(['product' => function ($query) {
                    $query->select('id', 'product_name', 'product_image', 'brand_id', 'category_id')
                        ->with(['brand:id,name', 'category' => function ($query) {
                            $query->with(['parent:id,name']);
                        }]);
                }, 'variant.attributeValues']);
            },
        ]);

        $summary = [
            'invoice_number' => $order->invoice_number,
            'created_at' => $order->created_at,
            'status' => $order->status,
            'payment_method' => $order->payment_method,
            'payment_status' => OrderPaymentStatus::format($order),
            'sub_total' => $order->sub_total,
            'shipping_charge' => $order->shipping_charge,
            'coupon_code' => $order->coupon_code,
            'discount_total' => $order->discount_total,
            'total_booking_amount' => $order->total_booking_amount,
            'grand_total' => $order->grand_total,
            'payable_amount' => $order->payable_amount,
            'due_amount' => $order->due_amount,
            ...$this->points($order),
            'order_lists' => $order->orderLists->map(fn ($line) => [
                'product_id' => $line->product_id,
                'product_variant_id' => $line->product_variant_id,
                'pre_owned_id' => $line->pre_owned_id,
                'quantity' => $line->quantity,
                'product_price' => $line->product_price,
                'discount_type' => $line->discount_type,
                'discount_amount' => $line->discount_amount,
                'product' => $line->product?->toArray(),
                'variant' => $line->variant ? [
                    'id' => $line->variant->id,
                    'sku' => $line->variant->sku,
                    'attribute_values' => $line->variant->attributeValues->map(fn ($value) => ['value' => $value->value])->all(),
                ] : null,
            ])->all(),
        ];

        if (! $includeCustomer) {
            return $summary;
        }

        $order->load([
            'contact:id,name,phone',
            'area:id,name',
            'district:id,name',
            'shippingAddress' => function ($query) {
                $query->with(['area:id,name', 'district:id,name', 'contact:id,name,phone']);
            },
        ]);

        return [
            ...$summary,
            'address' => $order->address,
            'contact' => $order->contact?->only(['name', 'phone']),
            'recipient' => $order->recipient_name ? ['name' => $order->recipient_name, 'phone' => $order->recipient_phone] : null,
            'area' => $order->area?->only(['name']),
            'district' => $order->district?->only(['name']),
            'shipping_address' => $order->shippingAddress ? [
                'street' => $order->shippingAddress->street,
                'area' => $order->shippingAddress->area?->only(['name']),
                'district' => $order->shippingAddress->district?->only(['name']),
                'contact' => $order->shippingAddress->contact?->only(['name', 'phone']),
            ] : null,
            'order_count' => $this->orders->countForContact($order->contact_id),
        ];
    }

    /**
     * The points this order gives. The POS adds them to the customer's balance when the order is
     * completed; before that they are what the order's lines promise, or 0 for an order that will
     * not be delivered.
     *
     * @return array{earned_points: int, points_credited: bool}
     */
    private function points(Order $order): array
    {
        $credited = (int) PointTransaction::query()->where('order_id', $order->id)->where('type', 'earn')->sum('points');

        if ($credited > 0) {
            return ['earned_points' => $credited, 'points_credited' => true];
        }

        $stopped = in_array((int) $order->status, [StatusEnum::Rejected->value, StatusEnum::Return->value, StatusEnum::Expired->value], true)
            || in_array((int) $order->payment_status, [
                OnlinePaymentStatusEnum::Failed->value,
                OnlinePaymentStatusEnum::Canceled->value,
                OnlinePaymentStatusEnum::Unsuccessful->value,
            ], true);

        return [
            'earned_points' => $order->contact_id && ! $stopped
                ? (int) $order->orderLists->whereNull('deleted_at')->sum('purchase_point')
                : 0,
            'points_credited' => false,
        ];
    }
}
