<?php

declare(strict_types=1);

namespace App\Models\Order;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property ?string $fbp
 * @property ?string $fbc
 * @property ?string $ttp
 * @property ?string $ttclid
 * @property ?string $ga_client_id
 * @property ?string $ga_session_id
 * @property ?string $source_url
 * @property ?string $user_agent
 * @property ?string $ip_address
 * @property ?bool $consent
 */
#[Fillable([
    'order_id',
    'fbp',
    'fbc',
    'ttp',
    'ttclid',
    'gclid',
    'ga_client_id',
    'ga_session_id',
    'source_url',
    'user_agent',
    'ip_address',
    'consent',
])]
class OrderAttribution extends Model
{
    protected function casts(): array
    {
        return [
            'consent' => 'boolean',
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
