<?php

declare(strict_types=1);

namespace App\Services\Conversion;

use App\Enums\ConversionEvent;
use App\Enums\ConversionStatus;
use App\Jobs\Conversion\SendOrderConversionJob;
use App\Models\Order\Order;
use App\Models\Order\OrderConversion;
use App\Repositories\Order\OrderConversionRepository;
use App\Services\Conversion\Platforms\ConversionPlatform;
use App\Services\Conversion\Platforms\GoogleAnalytics;
use App\Services\Conversion\Platforms\MetaConversions;
use App\Services\Conversion\Platforms\TikTokEvents;

/**
 * Reports real purchases, and their refunds, to the ad and analytics platforms that have keys set.
 */
class OrderConversionService
{
    public function __construct(
        private readonly OrderConversionRepository $conversions,
        private readonly MetaConversions $meta,
        private readonly TikTokEvents $tikTok,
        private readonly GoogleAnalytics $googleAnalytics,
    ) {}

    /**
     * Call this when a cash on delivery order is placed, or an online order gets its first
     * verified payment. Calling it again for the same order does nothing.
     */
    public function queuePurchase(Order $order): void
    {
        $this->queue($order, ConversionEvent::Purchase);
    }

    /**
     * Report the orders that were cancelled or returned after their purchase was counted.
     */
    public function queueRefunds(): int
    {
        $count = 0;

        foreach ($this->platformsFor(ConversionEvent::Refund) as $platform) {
            foreach ($this->conversions->ordersToRefund($platform->key()) as $order) {
                $this->queue($order, ConversionEvent::Refund);
                $count++;
            }
        }

        return $count;
    }

    public function platform(string $key): ?ConversionPlatform
    {
        return array_find($this->platforms(), fn (ConversionPlatform $platform): bool => $platform->key() === $key);
    }

    /**
     * Measurement must never fail an order or a payment, so errors here are only reported.
     */
    private function queue(Order $order, ConversionEvent $event): void
    {
        rescue(function () use ($order, $event) {
            $platforms = $this->platformsFor($event);

            if ($platforms === []) {
                return;
            }

            $status = $order->attribution?->consent === false ? ConversionStatus::Skipped : ConversionStatus::Pending;

            foreach ($platforms as $platform) {
                $conversion = $this->conversions->open($order, $platform->key(), $event, $status);

                if ($conversion instanceof OrderConversion && $status === ConversionStatus::Pending) {
                    SendOrderConversionJob::dispatch($conversion->id)->delay($platform->delaySeconds())->afterCommit();
                }
            }
        });
    }

    /**
     * @return list<ConversionPlatform>
     */
    private function platformsFor(ConversionEvent $event): array
    {
        return array_values(array_filter(
            $this->platforms(),
            fn (ConversionPlatform $platform): bool => $platform->isEnabled() && $platform->accepts($event),
        ));
    }

    /**
     * @return list<ConversionPlatform>
     */
    private function platforms(): array
    {
        return [$this->meta, $this->tikTok, $this->googleAnalytics];
    }
}
