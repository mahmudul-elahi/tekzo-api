<?php

declare(strict_types=1);

namespace App\Models\Order;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $fingerprint
 * @property ?int $order_id
 * @property ?array<string, mixed> $response
 * @property Carbon $started_at
 * @property ?Carbon $finished_at
 * @property-read ?Order $order
 */
#[Fillable(['key_hash', 'fingerprint', 'order_id', 'response', 'started_at', 'finished_at'])]
class OrderAttempt extends Model
{
    use MassPrunable;

    /** How long a key keeps returning its order. */
    private const int KEEP_DAYS = 2;

    protected function casts(): array
    {
        return [
            'response' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
