<?php

declare(strict_types=1);

namespace App\Services\Conversion;

use App\Models\Order\Order;
use App\Models\Order\OrderAttribution;
use App\Models\Order\OrderList;
use App\Support\PhoneNumber;
use Illuminate\Support\Str;

/**
 * The parts of an order every platform needs, with contact details normalised and hashed.
 */
final readonly class PurchaseData
{
    /** A day under the platforms' limit, which leaves room for the job's retries. */
    private const int MAX_EVENT_AGE_DAYS = 6;

    public function __construct(public Order $order) {}

    /**
     * When the order was placed. Meta and TikTok refuse events older than 7 days, so an order
     * paid later than that counts from now.
     */
    public function eventTime(): int
    {
        $placedAt = $this->order->created_at;

        return ($placedAt->gt(now()->subDays(self::MAX_EVENT_AGE_DAYS)) ? $placedAt : now())->getTimestamp();
    }

    public function value(): float
    {
        return round((float) $this->order->grand_total, 2);
    }

    /**
     * What the customer bought, at the price they paid per unit. The ID is the product ID,
     * the same one the website's own events use.
     *
     * @return list<array{id: string, name: string, quantity: int, price: float}>
     */
    public function items(): array
    {
        return $this->order->orderLists
            ->map(fn (OrderList $line): array => [
                'id' => (string) $line->product_id,
                'name' => (string) $line->product?->product_name,
                'quantity' => max((int) $line->quantity, 1),
                'price' => round($line->netPrice() / max((int) $line->quantity, 1), 2),
            ])
            ->values()
            ->all();
    }

    public function attribution(): ?OrderAttribution
    {
        return $this->order->attribution;
    }

    public function sourceUrl(): string
    {
        return $this->attribution()?->source_url ?? config('services.front_base_url').'/checkout';
    }

    public function hashedEmail(): ?string
    {
        return $this->hash(Str::lower(trim((string) $this->order->contact?->email)));
    }

    /**
     * Meta wants the country code without the plus sign, TikTok wants it with one.
     */
    public function hashedPhone(bool $withPlus): ?string
    {
        $phone = PhoneNumber::normalize((string) $this->order->contact?->phone);

        if (! PhoneNumber::isValid($phone)) {
            return null;
        }

        return $this->hash($withPlus ? $phone : ltrim($phone, '+'));
    }

    public function hashedFirstName(): ?string
    {
        return $this->hash(Str::before($this->name(), ' '));
    }

    public function hashedLastName(): ?string
    {
        return $this->hash(str_contains($this->name(), ' ') ? Str::afterLast($this->name(), ' ') : '');
    }

    /**
     * Lowercase, without spaces or punctuation: "Cox's Bazar" becomes "coxsbazar".
     */
    public function hashedCity(): ?string
    {
        return $this->hash((string) preg_replace('/[^\p{L}\p{M}]+/u', '', Str::lower((string) $this->order->district?->name)));
    }

    public function hashedCountry(): string
    {
        return hash('sha256', 'bd');
    }

    public function hashedCustomerId(): ?string
    {
        return $this->hash((string) $this->order->contact_id);
    }

    private function name(): string
    {
        return Str::lower(Str::squish((string) $this->order->contact?->name));
    }

    private function hash(string $value): ?string
    {
        return $value === '' ? null : hash('sha256', $value);
    }
}
