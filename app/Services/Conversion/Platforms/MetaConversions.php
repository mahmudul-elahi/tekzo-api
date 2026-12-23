<?php

declare(strict_types=1);

namespace App\Services\Conversion\Platforms;

use App\Enums\ConversionEvent;
use App\Services\Conversion\PurchaseData;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Meta Conversions API (Facebook and Instagram ads).
 */
class MetaConversions implements ConversionPlatform
{
    public function key(): string
    {
        return 'meta';
    }

    public function isEnabled(): bool
    {
        return filled(config('conversions.meta.pixel_id')) && filled(config('conversions.meta.access_token'));
    }

    public function accepts(ConversionEvent $event): bool
    {
        return $event === ConversionEvent::Purchase;
    }

    public function delaySeconds(): int
    {
        return 0;
    }

    public function send(ConversionEvent $event, string $eventId, PurchaseData $purchase): Response
    {
        $url = sprintf('https://graph.facebook.com/%s/%s/events', config('conversions.meta.api_version'), config('conversions.meta.pixel_id'));

        return Http::timeout(15)->acceptJson()->post($url, array_filter([
            'data' => [$this->event($eventId, $purchase)],
            'test_event_code' => config('conversions.meta.test_event_code'),
            'access_token' => config('conversions.meta.access_token'),
        ]));
    }

    public function wasAccepted(Response $response): bool
    {
        return $response->successful() && (int) $response->json('events_received') > 0;
    }

    /**
     * @return array<string, mixed>
     */
    private function event(string $eventId, PurchaseData $purchase): array
    {
        $attribution = $purchase->attribution();
        $items = $purchase->items();

        return [
            'event_name' => 'Purchase',
            'event_time' => $purchase->eventTime(),
            'event_id' => $eventId,
            'event_source_url' => $purchase->sourceUrl(),
            // Meta refuses website events without the visitor's browser name.
            'action_source' => $attribution?->user_agent ? 'website' : 'system_generated',
            'user_data' => array_filter([
                'em' => $purchase->hashedEmail(),
                'ph' => $purchase->hashedPhone(withPlus: false),
                'fn' => $purchase->hashedFirstName(),
                'ln' => $purchase->hashedLastName(),
                'ct' => $purchase->hashedCity(),
                'country' => $purchase->hashedCountry(),
                'external_id' => $purchase->hashedCustomerId(),
                'fbp' => $attribution?->fbp,
                'fbc' => $attribution?->fbc,
                'client_ip_address' => $attribution?->ip_address,
                'client_user_agent' => $attribution?->user_agent,
            ]),
            'custom_data' => [
                'currency' => config('conversions.currency'),
                'value' => $purchase->value(),
                'order_id' => $purchase->order->invoice_number,
                'content_type' => 'product',
                'content_ids' => array_column($items, 'id'),
                'contents' => array_map(fn (array $item): array => [
                    'id' => $item['id'],
                    'quantity' => $item['quantity'],
                    'item_price' => $item['price'],
                ], $items),
            ],
        ];
    }
}
