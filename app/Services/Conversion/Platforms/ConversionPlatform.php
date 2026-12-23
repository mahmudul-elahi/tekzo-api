<?php

declare(strict_types=1);

namespace App\Services\Conversion\Platforms;

use App\Enums\ConversionEvent;
use App\Services\Conversion\PurchaseData;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;

interface ConversionPlatform
{
    /** Its name in the order_conversions table. */
    public function key(): string;

    /** Whether its keys are set. */
    public function isEnabled(): bool;

    public function accepts(ConversionEvent $event): bool;

    /** How long to wait before reporting an order. */
    public function delaySeconds(): int;

    /**
     * @throws ConnectionException
     */
    public function send(ConversionEvent $event, string $eventId, PurchaseData $purchase): Response;

    /** Some platforms answer 200 and put the error in the body. */
    public function wasAccepted(Response $response): bool;
}
