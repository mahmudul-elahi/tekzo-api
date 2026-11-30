<?php

declare(strict_types=1);

namespace App\Repositories\Sale;

use App\Models\Sale\Sale;
use App\Models\Sale\SaleItem;
use App\Models\Sale\SaleReturn;
use App\Models\Sale\SaleReturnItem;
use App\Repositories\BaseRepository;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * A customer's purchases in the shops, recorded by the POS.
 */
class SaleRepository extends BaseRepository
{
    public function __construct(Sale $sale)
    {
        $this->model = $sale;
    }

    public function totalForContact(mixed $contactId): float
    {
        return (float) $this->query()->where('contact_id', $contactId)->sum('grand_total');
    }

    public function returnedTotalForContact(mixed $contactId): float
    {
        return (float) SaleReturn::query()->where('contact_id', $contactId)->sum('grand_total');
    }

    /**
     * The customer's shop purchases dated on or after the given day, as date and total.
     *
     * @return Collection<int, Sale>
     */
    public function salesSinceForContact(mixed $contactId, CarbonInterface $since): Collection
    {
        return $this->query()
            ->where('contact_id', $contactId)
            ->where('date', '>=', $since->toDateString())
            ->get(['id', 'date', 'grand_total']);
    }

    /**
     * The customer's shop returns dated on or after the given day, as date and total.
     *
     * @return Collection<int, SaleReturn>
     */
    public function returnsSinceForContact(mixed $contactId, CarbonInterface $since): Collection
    {
        return SaleReturn::query()
            ->where('contact_id', $contactId)
            ->where('date', '>=', $since->toDateString())
            ->get(['id', 'date', 'grand_total']);
    }

    /**
     * The serial-numbered devices the customer bought in a shop and still owns, newest purchase first,
     * with their sale and product. Products are loaded even when they are not sold online or were removed.
     *
     * @return Collection<int, SaleItem>
     */
    public function devicesForContact(mixed $contactId, int $limit): Collection
    {
        return $this->devicesQuery($contactId)
            ->with([
                'sale:id,date,full_invoice_number',
                'product' => fn ($q) => $q->withoutGlobalScope('isEcommerce')->withTrashed()
                    ->select(['id', 'product_name', 'product_image', 'warranty_day']),
            ])
            ->orderByDesc(Sale::query()->select('date')->whereColumn('sales.id', 'sale_items.sale_id'))
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    public function deviceCountForContact(mixed $contactId): int
    {
        return $this->devicesQuery($contactId)->count();
    }

    /**
     * @return Builder<SaleItem>
     */
    private function devicesQuery(mixed $contactId): Builder
    {
        return SaleItem::query()
            ->whereNotNull('serial_number')
            ->where('serial_number', '!=', '')
            ->whereHas('sale', fn ($q) => $q->where('contact_id', $contactId))
            ->whereNotIn('serial_number', SaleReturnItem::query()->whereNotNull('serial_number')->select('serial_number'));
    }
}
