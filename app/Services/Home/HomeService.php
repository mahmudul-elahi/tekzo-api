<?php

namespace App\Services\Home;

use App\Models\Brand\Brand;
use App\Models\News\News;
use App\Models\Offer\Offer;
use App\Models\PreOwned\PreOwned;
use App\Models\Product\Product;
use App\Models\Reels\ReelsVideo;
use App\Models\Slider\Slider;
use App\Repositories\Brand\BrandRepository;
use App\Repositories\News\NewsRepository;
use App\Repositories\Offer\OfferRepository;
use App\Repositories\PreOwned\PreOwnedRepository;
use App\Repositories\Product\ProductRepository;
use App\Repositories\Reels\ReelsVideoRepository;
use App\Repositories\Slider\SliderRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class HomeService
{
    public function __construct(
        private readonly SliderRepository $sliders,
        private readonly ProductRepository $products,
        private readonly OfferRepository $offers,
        private readonly BrandRepository $brands,
        private readonly NewsRepository $news,
        private readonly ReelsVideoRepository $reels,
        private readonly PreOwnedRepository $preOwneds,
    ) {}

    /**
     * Every slider and banner group shown on the home page.
     *
     * @return array{sliders: Collection<int, Slider>, banners: Collection<int, Slider>, flashSellBanner: ?Slider, newFeatureBanner: ?Slider, comingSoonBanner: ?Slider, fourCardBanners: Collection<int, Slider>, threeCardBanners: Collection<int, Slider>, homePageLargeBanner: ?Slider}
     */
    public function slidersAndBanners(): array
    {
        $sliders = $this->sliders->activeSlides();
        $banners = $this->sliders->plainBanners();

        $bannerFeatures = $this->sliders
            ->withBannerFeatures(['flash_sell', 'coming_soon', 'new_feature', 'home_large_banner'])
            ->keyBy('banner_feature');

        $fourCardBanners = $this->sliders->withBannerFeatures(['four_card']);
        $threeCardBanners = $this->sliders->withBannerFeatures(['three_card']);

        return [
            'sliders' => $sliders,
            'banners' => $banners,
            'flashSellBanner' => $bannerFeatures->get('flash_sell'),
            'newFeatureBanner' => $bannerFeatures->get('new_feature'),
            'comingSoonBanner' => $bannerFeatures->get('coming_soon'),
            'fourCardBanners' => $fourCardBanners,
            'threeCardBanners' => $threeCardBanners,
            'homePageLargeBanner' => $bannerFeatures->get('home_large_banner'),
        ];
    }

    /**
     * @param  array<int, string>  $columns
     * @return Collection<int, Brand>
     */
    public function activeBrands(array $columns): Collection
    {
        return $this->brands->activeOrdered($columns);
    }

    /**
     * @return Collection<int, Product>
     */
    public function flashSaleBlockProducts(): Collection
    {
        return $this->products->firstActiveForFlashSaleBlock();
    }

    /**
     * The products of every offer on the flash sale slider, or null when there is none. "offer"
     * is the one that ends first: the website counts down to it, so it never promises a deal
     * for longer than the deal runs.
     *
     * @param  array{search: mixed, brand: mixed, category: mixed, stock: mixed, min_price: mixed, max_price: mixed, sort_by: mixed}  $filters
     * @return array{offer: Offer, products: Collection<int, Product>}|null
     */
    public function currentFlashSale(array $filters): ?array
    {
        $offers = $this->offers->runningOnSlider();

        if ($offers->isEmpty()) {
            return null;
        }

        return [
            'offer' => $offers->first(),
            'products' => $this->products->activeInOffers($offers->modelKeys(), $filters),
        ];
    }

    /**
     * The public fields of a flash sale offer.
     *
     * @return array{id: int, slug: ?string, title: ?string, banner: ?string, mobile_banner: ?string, start_at: mixed, end_at: mixed}
     */
    public function flashSaleSummary(Offer $offer): array
    {
        return [
            'id' => $offer->id,
            'slug' => $offer->slug,
            'title' => $offer->title,
            'banner' => $offer->banner,
            'mobile_banner' => $offer->mobile_banner,
            'start_at' => $offer->start_at,
            'end_at' => $offer->end_at,
        ];
    }

    /**
     * @return Collection<int, Product>
     */
    public function featuredProducts(): Collection
    {
        return $this->products->featured();
    }

    /**
     * @return Collection<int, Product>
     */
    public function latestArrivals(): Collection
    {
        return $this->products->latestArrivals();
    }

    /**
     * @param  array{search: mixed, brand: mixed, category: mixed, stock: mixed, min_price: mixed, max_price: mixed, sort_by: mixed}  $filters
     */
    public function paginateNewArrivals(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->products->paginateNewArrivals($filters, $perPage);
    }

    /**
     * @return Collection<int, News>
     */
    public function news(): Collection
    {
        return $this->news->activeLatestFirst();
    }

    public function paginateNews(int $perPage): LengthAwarePaginator
    {
        return $this->news->paginateActiveLatestFirst($perPage);
    }

    /**
     * @return Collection<int, ReelsVideo>
     */
    public function reels(): Collection
    {
        return $this->reels->activeWithProducts();
    }

    /**
     * @return Collection<int, PreOwned>
     */
    public function latestPreOwneds(): Collection
    {
        return $this->preOwneds->latestUnsold();
    }
}
