<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The Google titles and descriptions of phones, written from live data so the price and
 * stock in the search result are the ones on the page.
 *
 * Titles leave out the site name: the website adds "| TEKZO" to every page itself.
 */
class ProductSeoText
{
    /**
     * Products in this category or below it get the written text. Others keep what staff entered.
     */
    public const string PHONE_CATEGORY = 'mobile-and-tablets';

    private const string TIMEZONE = 'Asia/Dhaka';

    /**
     * The month stands in for the price while the product can't be bought.
     *
     * @param  list<float>  $prices  the prices of the variants that can be bought now
     */
    public static function newTitle(string $name, array $prices): string
    {
        $price = $prices === []
            ? ' '.now(self::TIMEZONE)->format('F Y')
            : ': '.(self::isRange($prices) ? 'from ' : '').self::taka(min($prices));

        return "{$name} Price in Bangladesh{$price}";
    }

    /**
     * @param  list<float>  $prices  the prices of the variants that can be bought now
     */
    public static function newDescription(string $name, array $prices, bool $inStock, bool $isUpcoming): string
    {
        $status = match (true) {
            $isUpcoming => 'Coming soon',
            $inStock => 'In stock',
            default => 'Currently out of stock',
        };
        $priceText = $prices === [] ? '' : (self::isRange($prices) ? ' starts at ' : ' is ').self::taka(min($prices));

        return "{$name} price in Bangladesh{$priceText}. {$status}. See variants, warranty and EMI options at TEKZO.";
    }

    /**
     * @param  float|null  $lowestPrice  the cheapest unit on sale, null when all are sold
     */
    public static function usedTitle(string $name, ?float $lowestPrice): string
    {
        return "Used {$name} Price in Bangladesh".($lowestPrice === null ? '' : ' | From '.self::taka($lowestPrice));
    }

    public static function usedDescription(string $name, ?float $lowestPrice): string
    {
        return $lowestPrice === null
            ? "Used {$name} price in Bangladesh. Sold out right now. See recently sold phones and similar used models at TEKZO."
            : "Buy a used {$name} from ".self::taka($lowestPrice).'. Check battery health and condition for each phone at TEKZO.';
    }

    /**
     * Staff often end a title with the site name, which would then be shown twice.
     */
    public static function withoutSiteName(?string $title): ?string
    {
        return $title === null ? null : (string) preg_replace('/(\s*[|–-]\s*TEKZO)+\s*$/iu', '', $title);
    }

    /**
     * @param  non-empty-list<float>  $prices
     */
    private static function isRange(array $prices): bool
    {
        return min($prices) < max($prices);
    }

    private static function taka(float $amount): string
    {
        return '৳'.number_format($amount);
    }
}
