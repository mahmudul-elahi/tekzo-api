<?php

declare(strict_types=1);

namespace App\Models\Courier;

use Illuminate\Database\Eloquent\Model;

/**
 * A parcel booked with a courier (Pathao, Steadfast or REDX) by the POS for a sale.
 * raw_response keeps the courier's booking reply and every status webhook it sent, under webhook_events.
 */
class CourierOrder extends Model
{
    protected function casts(): array
    {
        return [
            'raw_response' => 'array',
        ];
    }
}
