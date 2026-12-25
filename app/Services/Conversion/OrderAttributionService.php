<?php

declare(strict_types=1);

namespace App\Services\Conversion;

use App\Models\Order\Order;
use App\Support\InternalApiToken;
use Illuminate\Http\Request;

/**
 * Stores the optional `tracking` object the website sends with a checkout.
 */
class OrderAttributionService
{
    /** Longest value kept per field. A cut-off ID is useless, so longer ones are dropped. */
    private const array MAX_LENGTHS = [
        'fbp' => 255,
        'fbc' => 1000,
        'ttp' => 255,
        'ttclid' => 1000,
        'gclid' => 1000,
        'ga_client_id' => 255,
        'ga_session_id' => 255,
        'source_url' => 2000,
        'user_agent' => 1000,
    ];

    /**
     * Whatever arrives here, the order stands: bad tracking data is ignored and errors are only reported.
     */
    public function remember(Order $order, Request $request): void
    {
        rescue(function () use ($order, $request) {
            $tracking = $request->input('tracking');

            if (! is_array($tracking)) {
                return;
            }

            $order->attribution()->create($this->clean($tracking, InternalApiToken::clientIp($request)));
        });
    }

    /**
     * A customer who refused tracking leaves only the refusal behind.
     *
     * @param  array<mixed>  $tracking
     * @return array<string, bool|string|null>
     */
    private function clean(array $tracking, string $ip): array
    {
        // No answer is "unknown". filter_var() would turn null into false, which is a refusal.
        $consent = isset($tracking['consent'])
            ? filter_var($tracking['consent'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
            : null;

        if ($consent === false) {
            return ['consent' => false];
        }

        $values = ['consent' => $consent, 'ip_address' => $ip];

        foreach (self::MAX_LENGTHS as $field => $maxLength) {
            $value = $tracking[$field] ?? null;
            $value = is_string($value) || is_int($value) ? trim((string) $value) : '';

            $values[$field] = $value !== '' && mb_check_encoding($value, 'UTF-8') && mb_strlen($value) <= $maxLength ? $value : null;
        }

        return $values;
    }
}
