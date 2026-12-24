<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Seo\PageSeoService;
use App\Services\Shop\ShopService;
use Illuminate\Pagination\LengthAwarePaginator;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * /shops?page=abc answered 500: the raw query value reached the page arithmetic.
 */
class ShopPageNumberTest extends TestCase
{
    #[DataProvider('pageNumbers')]
    public function test_the_shop_falls_back_to_page_one_for_an_invalid_page(string $page, int $expected): void
    {
        $this->mock(PageSeoService::class, fn (MockInterface $mock) => $mock->shouldReceive('forShopPage')->andReturnNull());
        $this->mock(ShopService::class, function (MockInterface $mock) use ($expected) {
            $mock->shouldReceive('paginateShop')->once()
                ->withArgs(fn (array $filters, int $perPage, mixed $page) => $page === $expected)
                ->andReturn(new LengthAwarePaginator([], 0, 12, $expected));
        });

        $this->getJson('/api/v1/shops?page='.$page)->assertOk();
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function pageNumbers(): array
    {
        return [
            'a number' => ['3', 3],
            'text' => ['abc', 1],
            'zero' => ['0', 1],
            'negative' => ['-2', 1],
            'empty' => ['', 1],
        ];
    }
}
