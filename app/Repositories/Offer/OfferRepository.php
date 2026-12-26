<?php

namespace App\Repositories\Offer;

use App\Models\Offer\Offer;
use App\Repositories\BaseRepository;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class OfferRepository extends BaseRepository
{
    public function __construct(Offer $offer)
    {
        $this->model = $offer;
    }

    public function paginateActiveLatestFirst(int $perPage): LengthAwarePaginator
    {
        return $this->query()
            ->orderByDesc('id')
            ->where('is_active', 1)
            ->paginate($perPage);
    }

    public function findActiveBySlug(string $slug): ?Offer
    {
        return $this->query()
            ->where('slug', $slug)
            ->where('is_active', 1)
            ->select('id', 'slug', 'title', 'description', 'banner', 'mobile_banner', 'start_at', 'end_at')
            ->first();
    }

    /**
     * The running offers ticked "Show on Slider" in the POS, the one that ends first on top.
     *
     * @return Collection<int, Offer>
     */
    public function runningOnSlider(): Collection
    {
        $now = Carbon::now('Asia/Dhaka')->format('Y-m-d H:i:s');

        return $this->query()
            ->where('is_active', 1)
            ->where('show_on_slider', 1)
            ->where('start_at', '<=', $now)
            ->where('end_at', '>=', $now)
            ->orderBy('end_at')
            ->orderByDesc('id')
            ->get();
    }
}
