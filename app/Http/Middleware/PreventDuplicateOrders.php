<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\GeneralException;
use App\Models\Order\Order;
use App\Services\Order\OrderAttemptService;
use App\Services\Order\OrderReplayService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

/**
 * With an Idempotency-Key header, a checkout that is sent again returns the order it already created.
 *
 * It runs before validation: by the time of a retry the cart is empty and the coupon used, so the
 * same request would no longer pass.
 */
class PreventDuplicateOrders
{
    public const string HEADER = 'Idempotency-Key';

    private const int MAX_KEY_LENGTH = 255;

    public function __construct(
        private readonly OrderAttemptService $attempts,
        private readonly OrderReplayService $replays,
    ) {}

    /**
     * @throws GeneralException
     */
    public function handle(Request $request, Closure $next): Response
    {
        $key = trim((string) $request->header(self::HEADER, ''));

        if ($key === '') {
            return $next($request);
        }

        if (strlen($key) > self::MAX_KEY_LENGTH) {
            throw new GeneralException('The Idempotency-Key is too long.', 422);
        }

        $attempt = $this->attempts->begin($key, $this->fingerprint($request));
        $answer = null;

        try {
            $response = $attempt->order instanceof Order
                ? new JsonResponse($this->replays->respond($attempt->order, $attempt->response))
                : $next($request);

            if ($response instanceof JsonResponse && $response->isSuccessful()) {
                $answer = $response->getData(true);
            }

            return $response;
        } finally {
            $this->attempts->finish($attempt, $answer);
        }
    }

    /**
     * The customer and what they ordered. Tracking data may differ between two tries of the same order.
     */
    private function fingerprint(Request $request): string
    {
        return hash('sha256', (string) json_encode([
            $request->path(),
            auth()->guard('customer')->id(),
            Arr::sortRecursive($request->except('tracking')),
        ]));
    }
}
