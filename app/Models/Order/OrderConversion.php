<?php

declare(strict_types=1);

namespace App\Models\Order;

use App\Enums\ConversionEvent;
use App\Enums\ConversionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $platform
 * @property ConversionEvent $event
 * @property string $event_id
 * @property ConversionStatus $status
 * @property int $attempts
 * @property ?Order $order
 */
#[Fillable([
    'order_id',
    'invoice_number',
    'platform',
    'event',
    'event_id',
    'status',
    'response',
    'attempts',
    'sent_at',
])]
class OrderConversion extends Model
{
    protected function casts(): array
    {
        return [
            'event' => ConversionEvent::class,
            'status' => ConversionStatus::class,
            'attempts' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
