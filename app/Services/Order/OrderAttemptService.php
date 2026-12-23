<?php

declare(strict_types=1);

namespace App\Services\Order;

use App\Exceptions\GeneralException;
use App\Models\Order\Order;
use App\Models\Order\OrderAttempt;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Remembers which order an Idempotency-Key created. One instance per request: it carries the
 * attempt from the middleware to the place the order is saved.
 */
class OrderAttemptService
{
    /** After this long a request that never finished is taken for crashed, and the key can be used again. */
    private const int ABANDONED_AFTER_SECONDS = 120;

    private ?OrderAttempt $current = null;

    /**
     * Reserve the key for this request. The unique index lets only one of two simultaneous requests through.
     *
     * @throws GeneralException 422 when the key belongs to another cart or customer, 409 while its first request runs
     */
    public function begin(string $key, string $fingerprint): OrderAttempt
    {
        $keyHash = hash('sha256', $key);

        try {
            return $this->current = OrderAttempt::query()->create([
                'key_hash' => $keyHash,
                'fingerprint' => $fingerprint,
                'started_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->current = $this->reopen($keyHash, $fingerprint);
        }
    }

    /**
     * Link the order to the running attempt. Call it in the transaction that creates the order,
     * so an order never exists without its key.
     */
    public function link(Order $order): void
    {
        $this->current?->update(['order_id' => $order->id]);
    }

    /**
     * Keep the answer of an attempt that created an order. One without an order frees the key,
     * so the customer can correct the form and try again.
     *
     * @param  array<string, mixed>|null  $response  null when the request failed
     */
    public function finish(OrderAttempt $attempt, ?array $response): void
    {
        $this->current = null;

        if (OrderAttempt::query()->whereKey($attempt->id)->whereNull('order_id')->delete()) {
            return;
        }

        $attempt->update(['response' => $response, 'finished_at' => now()]);
    }

    /**
     * @throws GeneralException
     */
    private function reopen(string $keyHash, string $fingerprint): OrderAttempt
    {
        $attempt = OrderAttempt::query()->where('key_hash', $keyHash)->first();

        // The first request failed and freed the key a moment ago.
        if (! $attempt instanceof OrderAttempt) {
            throw $this->stillRunning();
        }

        if (! hash_equals($attempt->fingerprint, $fingerprint)) {
            throw new GeneralException('This Idempotency-Key was already used for a different order.', 422);
        }

        // Taking over is one conditional update, so only one of several retries continues.
        $taken = OrderAttempt::query()
            ->whereKey($attempt->id)
            ->where('started_at', $attempt->started_at)
            ->where(fn ($query) => $query
                ->whereNotNull('finished_at')
                ->orWhere('started_at', '<', now()->subSeconds(self::ABANDONED_AFTER_SECONDS)))
            ->update(['started_at' => now(), 'finished_at' => null]);

        if (! $taken) {
            throw $this->stillRunning();
        }

        return $attempt->refresh();
    }

    private function stillRunning(): GeneralException
    {
        return new GeneralException('This order is still being placed. Please wait a moment and try again.', 409);
    }
}
