<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Repositories\Blog\BlogPostRepository;
use App\Repositories\Brand\BrandRepository;
use App\Repositories\Career\CareerRepository;
use App\Repositories\Category\CategoryRepository;
use App\Repositories\Outlet\OutletRepository;
use App\Repositories\Policy\PolicyRepository;
use App\Repositories\Product\ProductRepository;
use Illuminate\Database\QueryException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The website removes a page from Google when the API answers 404, so a 404 must mean
 * "does not exist" and never "something is broken right now".
 */
class NotFoundResponseTest extends TestCase
{
    /**
     * @param  class-string  $repository
     */
    #[DataProvider('pages')]
    public function test_an_unknown_page_returns_404_with_a_message(string $url, string $repository, string $method, string $message): void
    {
        $this->mock($repository)->shouldIgnoreMissing()->shouldReceive($method)->andReturnNull();

        $this->getJson("/api/v1/{$url}")->assertNotFound()->assertJson(['message' => $message]);
    }

    /**
     * @param  class-string  $repository
     */
    #[DataProvider('lookups')]
    public function test_a_database_failure_returns_500_and_not_404(string $url, string $repository, string $method): void
    {
        $this->mock($repository)->shouldReceive($method)->andThrow(new QueryException('mysql', 'select 1', [], new PDOException('gone away')));

        $this->getJson("/api/v1/{$url}")->assertInternalServerError()->assertHeader('Content-Type', 'application/json');
    }

    /**
     * @return array<string, array{string, class-string, string, string}>
     */
    public static function pages(): array
    {
        return [
            'product' => ['product/none', ProductRepository::class, 'findVisibleBySlugForDetail', 'Product not found'],
            'brand' => ['brand/none/products', BrandRepository::class, 'findWithDescriptionBySlug', 'Brand not found'],
            'category' => ['category/none', CategoryRepository::class, 'findBannerBySlug', 'Category not found'],
            'category products' => ['category/none/products', CategoryRepository::class, 'findWithChildrenBySlug', 'Category not found'],
            'policy' => ['policies/none', PolicyRepository::class, 'findByType', 'Policy not found'],
            'outlet' => ['outlets/none/detail', OutletRepository::class, 'findActiveBySlug', 'Outlet not found'],
            'blog post' => ['blogs/none', BlogPostRepository::class, 'findPublishedBySlug', 'Blog post not found'],
            'blog tag' => ['blog-tags/none', BlogPostRepository::class, 'findPublishedTagBySlug', 'Tag not found'],
            'job' => ['careers/none', CareerRepository::class, 'findActiveBySlug', 'Career not found'],
        ];
    }

    /**
     * @return array<string, array{string, class-string, string}>
     */
    public static function lookups(): array
    {
        return array_map(fn (array $page): array => array_slice($page, 0, 3), self::pages());
    }
}
