<?php

declare(strict_types=1);

namespace App\Services\Customer;

use App\Enums\StatusEnum;
use App\Models\Contact\Contact;
use App\Models\Elite\Elite;
use App\Models\Order\Order;
use App\Models\Sale\SaleItem;
use App\Models\Warranty\WarrantyClaim;
use App\Repositories\Elite\EliteRepository;
use App\Repositories\Order\OrderRepository;
use App\Repositories\Sale\SaleRepository;
use App\Repositories\Warranty\WarrantyClaimRepository;
use App\Services\Order\DeliveryTrackingService;
use App\Support\OrderStatus;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The customer dashboard's cards: spending online and in the shops, Elite progress,
 * devices under warranty and orders on their way.
 */
class CustomerDashboardService
{
    /**
     * How many of the customer's devices the dashboard lists.
     */
    private const int DEVICE_LIMIT = 6;

    /**
     * How many months the spending chart covers, the current month included.
     */
    private const int SPENDING_MONTHS = 12;

    /**
     * Every amount on the dashboard is in Bangladeshi taka.
     */
    private const string CURRENCY = 'BDT';

    public function __construct(
        private readonly OrderRepository $orders,
        private readonly SaleRepository $sales,
        private readonly EliteRepository $elites,
        private readonly WarrantyClaimRepository $warrantyClaims,
        private readonly DeliveryTrackingService $deliveryTracking,
    ) {}

    /**
     * What the customer has spent (delivered online orders, shop purchases less returns) and still owes.
     *
     * @return array{currency: string, online: float, in_store: float, total: float, amount_due: float}
     */
    public function spending(mixed $contactId): array
    {
        $online = $this->orders->deliveredTotalForContact($contactId);
        $inStore = $this->sales->totalForContact($contactId) - $this->sales->returnedTotalForContact($contactId);

        return [
            'currency' => self::CURRENCY,
            'online' => round($online, 2),
            'in_store' => round($inStore, 2),
            'total' => round($online + $inStore, 2),
            'amount_due' => round($this->orders->dueForContact($contactId), 2),
        ];
    }

    /**
     * Spending per month for the last 12 months, oldest first; months without spending show 0.
     *
     * @return list<array{month: string, online: float, in_store: float}>
     */
    public function monthlySpending(mixed $contactId): array
    {
        $since = now()->startOfMonth()->subMonths(self::SPENDING_MONTHS - 1);

        $online = $this->totalsByMonth(
            $this->orders->deliveredSinceForContact($contactId, $since)
                ->map(fn (Order $order) => [$order->created_at, (float) $order->grand_total])
        );
        $inStore = $this->totalsByMonth(
            $this->sales->salesSinceForContact($contactId, $since)
                ->map(fn ($sale) => [Carbon::parse($sale->date), (float) $sale->grand_total])
                ->concat($this->sales->returnsSinceForContact($contactId, $since)
                    ->map(fn ($return) => [Carbon::parse($return->date), -(float) $return->grand_total]))
        );

        return collect(range(0, self::SPENDING_MONTHS - 1))
            ->map(function (int $offset) use ($since, $online, $inStore) {
                $month = $since->copy()->addMonths($offset)->format('Y-m');

                return [
                    'month' => $month,
                    'online' => round($online[$month] ?? 0, 2),
                    'in_store' => round($inStore[$month] ?? 0, 2),
                ];
            })
            ->all();
    }

    /**
     * This month's spending against last month's, for a growth badge. The change is null when
     * nothing was spent last month, because there is nothing to compare with.
     *
     * @param  list<array{month: string, online: float, in_store: float}>  $monthlySpending
     * @return array{currency: string, this_month: float, last_month: float, change_percent: ?float}
     */
    public function spendingGrowth(array $monthlySpending): array
    {
        $total = fn (?array $month) => $month === null ? 0.0 : $month['online'] + $month['in_store'];
        $thisMonth = $total($monthlySpending[count($monthlySpending) - 1] ?? null);
        $lastMonth = $total($monthlySpending[count($monthlySpending) - 2] ?? null);

        return [
            'currency' => self::CURRENCY,
            'this_month' => round($thisMonth, 2),
            'last_month' => round($lastMonth, 2),
            'change_percent' => $lastMonth > 0 ? round(($thisMonth - $lastMonth) * 100 / $lastMonth, 1) : null,
        ];
    }

    /**
     * The customer's points, current Elite tier and how far they are from the next one.
     *
     * @return array{points: int, current: ?array{id: int, status_name: string, point: int}, next: ?array{id: int, status_name: string, point: int}, points_to_next: int, progress_percent: int}
     */
    public function eliteProgress(Contact $customer): array
    {
        $points = (int) ($customer->total_points ?? 0);
        $tiers = $this->elites->orderedByPoint();

        $next = $tiers->first(fn (Elite $tier) => (int) $tier->point > $points);
        $reachedPoint = (int) ($tiers->last(fn (Elite $tier) => (int) $tier->point <= $points)?->point ?? 0);

        $progressPercent = 100;
        if ($next instanceof Elite) {
            $progressPercent = (int) floor(($points - $reachedPoint) * 100 / ((int) $next->point - $reachedPoint));
        }

        return [
            'points' => $points,
            'current' => $this->tier($customer->elite),
            'next' => $this->tier($next),
            'points_to_next' => $next instanceof Elite ? (int) $next->point - $points : 0,
            'progress_percent' => $progressPercent,
        ];
    }

    /**
     * The devices the customer bought in a shop and still owns, newest first, with their warranty.
     *
     * @return array{count: int, items: list<array{serial_number: string, product_name: ?string, product_image: ?string, invoice_number: ?string, purchased_on: ?string, warranty_ends_on: ?string, warranty_days_left: ?int, is_under_warranty: ?bool, warranty_claim: ?array{id: int, status: array<string, mixed>, submitted_at: ?string}}>}
     */
    public function devices(mixed $contactId): array
    {
        $today = now()->startOfDay();
        $devices = $this->sales->devicesForContact($contactId, self::DEVICE_LIMIT);
        $claims = $this->warrantyClaims->latestForSerials($devices->pluck('serial_number')->all());

        return [
            'count' => $this->sales->deviceCountForContact($contactId),
            'items' => $devices
                ->map(fn (SaleItem $item) => $this->device($item, $today, $claims->get($item->serial_number)))
                ->values()
                ->all(),
        ];
    }

    /**
     * The customer's orders not yet delivered, cancelled or returned, newest first, each with its delivery tracking.
     *
     * @return list<array<string, mixed>>
     */
    public function activeOrders(mixed $contactId): array
    {
        return $this->orders->activeForContact($contactId)
            ->map(fn (Order $order) => [
                'id' => $order->id,
                'invoice_number' => $order->invoice_number,
                'status' => OrderStatus::format($order->status),
                'currency' => self::CURRENCY,
                'grand_total' => round((float) $order->grand_total, 2),
                'due_amount' => round((float) $order->due_amount, 2),
                'ordered_at' => $order->created_at?->toIso8601String(),
                'tracking' => $this->deliveryTracking->details($order),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, array{0: CarbonInterface, 1: float}>  $amounts
     * @return array<string, float>
     */
    private function totalsByMonth(Collection $amounts): array
    {
        return $amounts
            ->groupBy(fn (array $amount) => $amount[0]->format('Y-m'))
            ->map(fn (Collection $month) => $month->sum(fn (array $amount) => $amount[1]))
            ->all();
    }

    /**
     * @return ?array{id: int, status_name: string, point: int}
     */
    private function tier(?Elite $tier): ?array
    {
        if (! $tier instanceof Elite) {
            return null;
        }

        return ['id' => $tier->id, 'status_name' => $tier->status_name, 'point' => (int) $tier->point];
    }

    /**
     * @return array{serial_number: string, product_name: ?string, product_image: ?string, invoice_number: ?string, purchased_on: ?string, warranty_ends_on: ?string, warranty_days_left: ?int, is_under_warranty: ?bool, warranty_claim: ?array{id: int, status: array{id: int, key: string, label: string, color: string}, submitted_at: ?string}}
     */
    private function device(SaleItem $item, CarbonInterface $today, ?WarrantyClaim $claim): array
    {
        $purchasedOn = $item->sale?->date ? Carbon::parse($item->sale->date)->startOfDay() : null;
        $warrantyDays = (int) ($item->product?->warranty_day ?? 0);
        $warrantyEndsOn = $purchasedOn && $warrantyDays > 0 ? $purchasedOn->copy()->addDays($warrantyDays) : null;

        return [
            'serial_number' => $item->serial_number,
            'product_name' => $item->product?->product_name,
            'product_image' => $item->product?->product_image,
            'invoice_number' => $item->sale?->full_invoice_number,
            'purchased_on' => $purchasedOn?->toDateString(),
            'warranty_ends_on' => $warrantyEndsOn?->toDateString(),
            'warranty_days_left' => $warrantyEndsOn ? max(0, (int) $today->diffInDays($warrantyEndsOn, false)) : null,
            'is_under_warranty' => $warrantyEndsOn ? $today->lte($warrantyEndsOn) : null,
            'warranty_claim' => $claim instanceof WarrantyClaim ? [
                'id' => $claim->id,
                'status' => $this->claimStatus($claim->status),
                'submitted_at' => $claim->created_at?->toIso8601String(),
            ] : null,
        ];
    }

    /**
     * A warranty claim's status as the customer sees it; the POS moves a claim from pending to approved or rejected.
     *
     * @return array{id: int, key: string, label: string, color: string}
     */
    private function claimStatus(mixed $status): array
    {
        $known = StatusEnum::tryFrom((int) $status);

        return [
            'id' => (int) $status,
            'key' => $known?->name ?? 'unknown',
            'label' => match ($known) {
                StatusEnum::Pending => 'Submitted',
                StatusEnum::Approved => 'Approved',
                StatusEnum::Rejected => 'Rejected',
                default => 'Unknown',
            },
            'color' => $known?->color() ?? 'secondary',
        ];
    }
}
