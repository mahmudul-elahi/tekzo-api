<?php

declare(strict_types=1);

namespace App\Services\Order;

use App\Models\Courier\CourierOrder;
use App\Models\Order\Order;
use App\Models\Sale\Sale;
use App\Support\OrderStatus;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Throwable;

/**
 * Where an online order is on its way to the customer.
 *
 * The shop confirms an online order in the POS (order_confirmations), bills it as a POS sale with the
 * confirmation's invoice number, and books the parcel with a courier for that sale (courier_orders).
 * The courier's status webhooks are kept on the parcel, so the delivery steps are read from there.
 */
class DeliveryTrackingService
{
    /**
     * Couriers' public names and parcel-tracking pages.
     *
     * @var array<string, array{name: string, tracking_url: ?string}>
     */
    private const array COURIERS = [
        'pathao' => ['name' => 'Pathao', 'tracking_url' => 'https://merchant.pathao.com/tracking?consignment_id=%s'],
        'steadfast' => ['name' => 'Steadfast', 'tracking_url' => null],
        'redx' => ['name' => 'REDX', 'tracking_url' => 'https://redx.com.bd/track-parcel/?trackingId=%s'],
    ];

    /**
     * Webhook events that carry no new delivery step.
     *
     * @var list<string>
     */
    private const array SILENT_EVENTS = ['updated', 'consignment_update'];

    /**
     * The order with its delivery tracking, for the polling endpoint.
     *
     * @return array<string, mixed>
     */
    public function track(Order $order): array
    {
        return [
            'order_id' => $order->id,
            'invoice_number' => $order->invoice_number,
            'status' => OrderStatus::format($order->status),
            ...$this->details($order),
        ];
    }

    /**
     * The courier, its tracking link and every delivery step so far. The courier sends no
     * delivery estimate or location, so those two are always null.
     *
     * @return array{courier: ?array{provider: string, name: string, consignment_id: ?string, tracking_code: ?string, status: ?string, status_label: ?string}, tracking_url: ?string, steps: list<array{status: string, label: string, message: ?string, at: ?string}>, delivery_note: ?string, estimated_delivery_at: null, last_location: null, last_updated_at: ?string}
     */
    public function details(Order $order): array
    {
        $order->loadMissing('latestConfirmation');
        $confirmation = $order->latestConfirmation;
        $parcel = $this->parcelFor($confirmation?->invoice_no);
        $steps = $parcel instanceof CourierOrder ? $this->steps($parcel) : [];

        return [
            'courier' => $parcel instanceof CourierOrder ? $this->courier($parcel) : null,
            'tracking_url' => $this->trackingUrl($parcel) ?? ($confirmation?->track_url ?: null),
            'steps' => $steps,
            'delivery_note' => $confirmation?->delivery_note ?: null,
            'estimated_delivery_at' => null,
            'last_location' => null,
            'last_updated_at' => $this->lastUpdatedAt($order, $parcel, $steps),
        ];
    }

    private function parcelFor(?string $invoiceNumber): ?CourierOrder
    {
        if (! $invoiceNumber) {
            return null;
        }

        $saleId = Sale::query()->where('full_invoice_number', $invoiceNumber)->value('id');

        if ($saleId === null) {
            return null;
        }

        return CourierOrder::query()->where('sale_id', $saleId)->latest('id')->first();
    }

    /**
     * Only the parcel's tracking details: the stored reply also holds the recipient's personal data.
     *
     * @return array{provider: string, name: string, consignment_id: ?string, tracking_code: ?string, status: ?string, status_label: ?string}
     */
    private function courier(CourierOrder $parcel): array
    {
        $provider = (string) $parcel->provider;

        return [
            'provider' => $provider,
            'name' => self::COURIERS[$provider]['name'] ?? Str::headline($provider),
            'consignment_id' => $parcel->consignment_id,
            'tracking_code' => $parcel->tracking_code,
            'status' => $parcel->status,
            'status_label' => $parcel->status ? $this->label($parcel->status) : null,
        ];
    }

    /**
     * The courier's delivery steps, oldest first.
     *
     * @return list<array{status: string, label: string, message: ?string, at: ?string}>
     */
    private function steps(CourierOrder $parcel): array
    {
        $events = $parcel->raw_response['webhook_events'] ?? [];

        if (! is_array($events)) {
            return [];
        }

        $steps = [];

        foreach ($events as $event) {
            $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
            $status = $event['status'] ?? $payload['order_status'] ?? $payload['status'] ?? $payload['event'] ?? null;

            if (! is_string($status) || $status === '') {
                continue;
            }

            $status = Str::after($status, 'order.');

            if (in_array($status, self::SILENT_EVENTS, true)) {
                continue;
            }

            $message = $event['message_en'] ?? $payload['tracking_message'] ?? null;

            $steps[] = [
                'status' => $status,
                'label' => $this->label($status),
                'message' => is_string($message) && $message !== '' ? $message : null,
                'at' => $this->isoTime($event['received_at'] ?? null),
            ];
        }

        return $steps;
    }

    private function trackingUrl(?CourierOrder $parcel): ?string
    {
        if (! $parcel instanceof CourierOrder) {
            return null;
        }

        if ($parcel->provider === 'steadfast') {
            $link = $parcel->raw_response['consignment']['tracking_link'] ?? null;

            return is_string($link) && $link !== '' ? $link : null;
        }

        $pattern = self::COURIERS[$parcel->provider]['tracking_url'] ?? null;
        $reference = $parcel->provider === 'redx' ? $parcel->tracking_code : $parcel->consignment_id;

        return $pattern && $reference ? sprintf($pattern, rawurlencode((string) $reference)) : null;
    }

    /**
     * @param  list<array{status: string, label: string, message: ?string, at: ?string}>  $steps
     */
    private function lastUpdatedAt(Order $order, ?CourierOrder $parcel, array $steps): ?string
    {
        $lastStep = $steps === [] ? null : $steps[array_key_last($steps)]['at'];

        return $lastStep
            ?? $parcel?->updated_at?->toIso8601String()
            ?? $order->updated_at?->toIso8601String();
    }

    /**
     * "at-the-sorting-hub", "in_review" or "Pickup Cancel" as a sentence-case label.
     */
    private function label(string $status): string
    {
        return Str::ucfirst(Str::lower(trim((string) preg_replace('/[\s_\-.]+/', ' ', $status))));
    }

    private function isoTime(mixed $time): ?string
    {
        if (! is_string($time) || $time === '') {
            return null;
        }

        try {
            return Carbon::parse($time)->toIso8601String();
        } catch (Throwable) {
            return null;
        }
    }
}
