<?php

declare(strict_types=1);

namespace App\Repositories\Order;

use App\Enums\ConversionEvent;
use App\Enums\ConversionStatus;
use App\Enums\StatusEnum;
use App\Models\Order\Order;
use App\Models\Order\OrderConversion;
use App\Repositories\BaseRepository;
use Illuminate\Database\Eloquent\Collection;

class OrderConversionRepository extends BaseRepository
{
    /** Orders that ended without a sale. */
    private const array REFUNDED_STATUSES = [
        StatusEnum::Rejected->value,
        StatusEnum::Return->value,
        StatusEnum::Expired->value,
    ];

    /** How far back a cancelled or returned order is still looked for. */
    private const int REFUND_WINDOW_DAYS = 90;

    public function __construct(OrderConversion $conversion)
    {
        $this->model = $conversion;
    }

    /**
     * The log row for this event on this platform, or null when it already has one.
     */
    public function open(Order $order, string $platform, ConversionEvent $event, ConversionStatus $status): ?OrderConversion
    {
        $conversion = $this->query()->createOrFirst(
            ['platform' => $platform, 'event_id' => $event->idFor($order->invoice_number)],
            ['order_id' => $order->id, 'invoice_number' => $order->invoice_number, 'event' => $event, 'status' => $status],
        );

        return $conversion instanceof OrderConversion && $conversion->wasRecentlyCreated ? $conversion : null;
    }

    public function findWithOrder(int $id): ?OrderConversion
    {
        return $this->query()
            ->with(['order.contact', 'order.district', 'order.attribution', 'order.orderLists.product:id,product_name'])
            ->find($id);
    }

    /**
     * Orders whose purchase the platform counted and that were cancelled or returned since.
     *
     * @return Collection<int, Order>
     */
    public function ordersToRefund(string $platform): Collection
    {
        $reported = fn (ConversionEvent $event) => OrderConversion::query()
            ->select('order_id')
            ->where('platform', $platform)
            ->where('event', $event)
            ->when($event === ConversionEvent::Purchase, fn ($query) => $query->where('status', ConversionStatus::Sent));

        return Order::query()
            ->with('attribution')
            ->whereIn('status', self::REFUNDED_STATUSES)
            ->where('created_at', '>=', now()->subDays(self::REFUND_WINDOW_DAYS))
            ->whereIn('id', $reported(ConversionEvent::Purchase))
            ->whereNotIn('id', $reported(ConversionEvent::Refund))
            ->get();
    }
}
