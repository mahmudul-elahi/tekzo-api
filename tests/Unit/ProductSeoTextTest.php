<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ProductSeoText;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductSeoTextTest extends TestCase
{
    public function test_the_title_has_the_month_in_bangladesh(): void
    {
        Carbon::setTestNow('2026-12-31 19:00:00 UTC');

        $this->assertSame('Redmi 15 Price in Bangladesh January 2027', ProductSeoText::newTitle('Redmi 15'));
    }

    #[DataProvider('descriptions')]
    public function test_the_price_is_shown_only_while_the_phone_can_be_bought(float $price, bool $inStock, bool $isUpcoming, string $expected): void
    {
        $this->assertSame(
            "Redmi 15 price in Bangladesh{$expected}. See variants, warranty and EMI options at TEKZO.",
            ProductSeoText::newDescription('Redmi 15', $price, $inStock, $isUpcoming),
        );
    }

    /**
     * @return array<string, array{float, bool, bool, string}>
     */
    public static function descriptions(): array
    {
        return [
            'in stock' => [18999, true, false, ' is ৳18,999. In stock'],
            'sold out' => [18999, false, false, '. Currently out of stock'],
            'upcoming' => [18999, true, true, '. Coming soon'],
            'no price yet' => [0, true, false, '. In stock'],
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
