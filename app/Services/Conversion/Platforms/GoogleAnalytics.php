<?php

declare(strict_types=1);

namespace App\Services\Conversion\Platforms;

use App\Enums\ConversionEvent;
use App\Services\Conversion\PurchaseData;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Google Analytics 4, through the Measurement Protocol. Google answers 204 to everything it
 * receives, so a "sent" row means delivered, not checked.
 */
class GoogleAnalytics implements ConversionPlatform
{
    private const string URL = 'https://www.google-analytics.com/mp/collect';

    /** Google drops events dated further back than this. */
    private const int MAX_BACKDATE_HOURS = 71;

    public function key(): string
    {
        return 'ga4';
    }

    public function isEnabled(): bool
    {
        return filled(config('conversions.ga4.measurement_id')) && filled(config('conversions.ga4.api_secret'));
    }

    public function accepts(ConversionEvent $event): bool
    {
        return true;
    }

    public function delaySeconds(): int
    {
        return 0;
    }

    public function send(ConversionEvent $event, string $eventId, PurchaseData $purchase): Response
    {
        $attribution = $purchase->attribution();
        $placedAt = $purchase->order->created_at;
        $isBackdated = $event === ConversionEvent::Purchase && $placedAt->gt(now()->subHours(self::MAX_BACKDATE_HOURS));

        return Http::timeout(15)
            ->withQueryParameters([
                'measurement_id' => config('conversions.ga4.measurement_id'),
                'api_secret' => config('conversions.ga4.api_secret'),
            ])
            ->post(self::URL, array_filter([
                // Google requires one. Without the visitor's own, the sale still counts, only unattributed.
                'client_id' => $attribution?->ga_client_id ?? 'order.'.$purchase->order->id,
                'timestamp_micros' => $isBackdated ? $placedAt->getTimestamp() * 1_000_000 : null,
                'events' => [['name' => $event->value, 'params' => $this->params($event, $purchase)]],
            ]));
    }

    public function wasAccepted(Response $response): bool
    {
        return $response->successful();
    }

    /**
     * @return array<string, mixed>
     */
    private function params(ConversionEvent $event, PurchaseData $purchase): array
    {
        $order = $purchase->order;

        return array_filter([
            'transaction_id' => $order->invoice_number,
            'value' => $purchase->value(),
            'currency' => config('conversions.currency'),
            'shipping' => (float) $order->shipping_charge,
            'coupon' => $order->coupon_code,
            // The visit the customer bought in. A refund happens long after it.
            'session_id' => $event === ConversionEvent::Purchase ? $purchase->attribution()?->ga_session_id : null,
            'engagement_time_msec' => $event === ConversionEvent::Purchase ? 1 : null,
            'items' => array_map(fn (array $item): array => [
                'item_id' => $item['id'],
                'item_name' => $item['name'],
                'quantity' => $item['quantity'],
                'price' => $item['price'],
            ], $purchase->items()),
        ], fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
