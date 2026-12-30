<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ProductSeoText;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductSeoTextTest extends TestCase
{
    /**
     * @param  list<float>  $prices
     */
    #[DataProvider('newTitles')]
    public function test_the_title_has_the_price_or_else_the_month_in_bangladesh(array $prices, string $expected): void
    {
        Carbon::setTestNow('2026-12-31 19:00:00 UTC');

        $this->assertSame("Redmi 15 Price in Bangladesh{$expected}", ProductSeoText::newTitle('Redmi 15', $prices));
    }

    /**
     * @return array<string, array{list<float>, string}>
     */
    public static function newTitles(): array
    {
        return [
            'one price' => [[23000.0, 23000.0], ': ৳23,000'],
            'different prices' => [[26000.0, 23000.0], ': from ৳23,000'],
            'nothing on sale' => [[], ' January 2027'],
        ];
    }

    /**
     * @param  list<float>  $prices
     */
    #[DataProvider('descriptions')]
    public function test_the_description_has_the_price_and_the_stock(array $prices, bool $inStock, bool $isUpcoming, string $expected): void
    {
        $this->assertSame(
            "Redmi 15 price in Bangladesh{$expected}. See variants, warranty and EMI options at TEKZO.",
            ProductSeoText::newDescription('Redmi 15', $prices, $inStock, $isUpcoming),
        );
    }

    /**
     * @return array<string, array{list<float>, bool, bool, string}>
     */
    public static function descriptions(): array
    {
        return [
            'in stock' => [[18999.0], true, false, ' is ৳18,999. In stock'],
            'different prices' => [[18999.0, 21999.0], true, false, ' starts at ৳18,999. In stock'],
            'sold out' => [[], false, false, '. Currently out of stock'],
            'upcoming' => [[], false, true, '. Coming soon'],
            'no price yet' => [[], true, false, '. In stock'],
        ];
    }

    #[DataProvider('titles')]
    public function test_the_site_name_is_taken_off_the_end_of_a_title(?string $title, ?string $expected): void
    {
        $this->assertSame($expected, ProductSeoText::withoutSiteName($title));
    }

    /**
     * @return array<string, array{?string, ?string}>
     */
    public static function titles(): array
    {
        return [
            'once' => ['Used iPhone 15 | TEKZO', 'Used iPhone 15'],
            'twice' => ['Used iPhone 15 | Tekzo | TEKZO ', 'Used iPhone 15'],
            'inside the title' => ['TEKZO Care for iPhone', 'TEKZO Care for iPhone'],
            'no title' => [null, null],
        ];
    }
}
