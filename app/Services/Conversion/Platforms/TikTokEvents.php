<?php

declare(strict_types=1);

namespace App\Services\Conversion\Platforms;

use App\Enums\ConversionEvent;
use App\Services\Conversion\PurchaseData;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * TikTok Events API.
 */
class TikTokEvents implements ConversionPlatform
{
    private const string URL = 'https://business-api.tiktok.com/open_api/v1.3/event/track/';

    /**
     * TikTok merges the browser's copy of a sale with ours only when they arrive more than
     * 5 minutes apart.
     */
    private const int DELAY_SECONDS = 600;

    public function key(): string
    {
        return 'tiktok';
    }

    public function isEnabled(): bool
    {
        return filled(config('conversions.tiktok.pixel_code')) && filled(config('conversions.tiktok.access_token'));
    }

    public function accepts(ConversionEvent $event): bool
    {
        return $event === ConversionEvent::Purchase;
    }

    public function delaySeconds(): int
    {
        return self::DELAY_SECONDS;
    }

    public function send(ConversionEvent $event, string $eventId, PurchaseData $purchase): Response
    {
        return Http::timeout(15)
            ->acceptJson()
            ->withHeaders(['Access-Token' => config('conversions.tiktok.access_token')])
            ->post(self::URL, array_filter([
                'event_source' => 'web',
                'event_source_id' => config('conversions.tiktok.pixel_code'),
                'test_event_code' => config('conversions.tiktok.test_event_code'),
                'data' => [$this->event($eventId, $purchase)],
            ]));
    }

    public function wasAccepted(Response $response): bool
    {
        return $response->successful() && $response->json('code') === 0;
    }

    /**
     * @return array<string, mixed>
     */
    private function event(string $eventId, PurchaseData $purchase): array
    {
        $attribution = $purchase->attribution();

        return [
            'event' => config('conversions.tiktok.event_name'),
            'event_time' => $purchase->eventTime(),
            'event_id' => $eventId,
            'user' => array_filter([
                'email' => $purchase->hashedEmail(),
                'phone' => $purchase->hashedPhone(withPlus: true),
                'external_id' => $purchase->hashedCustomerId(),
                'ttp' => $attribution?->ttp,
                'ttclid' => $attribution?->ttclid,
                'ip' => $attribution?->ip_address,
                'user_agent' => $attribution?->user_agent,
            ]),
            'page' => ['url' => $purchase->sourceUrl()],
            'properties' => [
                'currency' => config('conversions.currency'),
                'value' => $purchase->value(),
                'order_id' => $purchase->order->invoice_number,
                'content_type' => 'product',
                'contents' => array_map(fn (array $item): array => [
                    'content_id' => $item['id'],
                    'content_name' => $item['name'],
                    'quantity' => $item['quantity'],
                    'price' => $item['price'],
                ], $purchase->items()),
            ],
        ];
    }
}
