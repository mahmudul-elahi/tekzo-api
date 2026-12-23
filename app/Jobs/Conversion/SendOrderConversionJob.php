<?php

declare(strict_types=1);

namespace App\Jobs\Conversion;

use App\Enums\ConversionStatus;
use App\Models\Order\OrderConversion;
use App\Repositories\Order\OrderConversionRepository;
use App\Services\Conversion\OrderConversionService;
use App\Services\Conversion\Platforms\ConversionPlatform;
use App\Services\Conversion\PurchaseData;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;

/**
 * Sends one purchase or refund to one platform and records the answer. Each platform has its
 * own job, so an outage at one doesn't delay or repeat the others.
 */
class SendOrderConversionJob implements ShouldQueue
{
    use Queueable;

    /**
     * Seconds to wait before each retry: about 9 hours in all.
     *
     * @var list<int>
     */
    public const array RETRY_DELAYS = [60, 600, 3600, 28800];

    private const int MAX_RESPONSE_LENGTH = 2000;

    public int $tries = 5;

    public function __construct(public readonly int $conversionId) {}

    public function handle(OrderConversionRepository $conversions, OrderConversionService $service): void
    {
        $conversion = $conversions->findWithOrder($this->conversionId);

        if (! $conversion?->order || $conversion->status === ConversionStatus::Sent) {
            return;
        }

        $platform = $service->platform($conversion->platform);

        if (! $platform?->isEnabled()) {
            $this->record($conversion, ConversionStatus::Failed, 'The keys of this platform are no longer set.');

            return;
        }

        try {
            $response = $platform->send($conversion->event, $conversion->event_id, new PurchaseData($conversion->order));
        } catch (ConnectionException) {
            // The exception's own message can hold the request URL, and with it a secret.
            $this->retryLater($conversion, 'No answer from the platform.');

            return;
        }

        $this->handleResponse($conversion, $platform, $response);
    }

    private function handleResponse(OrderConversion $conversion, ConversionPlatform $platform, Response $response): void
    {
        $summary = "HTTP {$response->status()} {$response->body()}";

        if ($platform->wasAccepted($response)) {
            $this->record($conversion, ConversionStatus::Sent, $summary);

            return;
        }

        $this->retryLater($conversion, $summary);
    }

    /**
     * Released rather than thrown, so the last answer stays in the log table and nothing
     * surfaces where the order was placed.
     */
    private function retryLater(OrderConversion $conversion, string $reason): void
    {
        $isLastAttempt = $this->attempts() >= $this->tries;

        $this->record($conversion, $isLastAttempt ? ConversionStatus::Failed : ConversionStatus::Pending, $reason);

        if (! $isLastAttempt) {
            $this->release(self::RETRY_DELAYS[min($this->attempts(), count(self::RETRY_DELAYS)) - 1]);
        }
    }

    private function record(OrderConversion $conversion, ConversionStatus $status, string $response): void
    {
        $conversion->update([
            'status' => $status,
            'response' => Str::limit($response, self::MAX_RESPONSE_LENGTH),
            'attempts' => $conversion->attempts + 1,
            'sent_at' => $status === ConversionStatus::Sent ? now() : null,
        ]);
    }
}
