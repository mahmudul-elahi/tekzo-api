<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ProductSearchText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProductSearchTextTest extends TestCase
{
    #[DataProvider('typedSearches')]
    public function test_typed_searches_become_the_catalogue_spelling(string $typed, string $expected): void
    {
        $this->assertSame($expected, ProductSearchText::normalize($typed));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function typedSearches(): array
    {
        return [
            'split apple names' => ['i phone 17 mac book air pods', 'iphone 17 macbook airpods'],
            'split audio names' => ['ear buds head-phone neck band', 'earbuds headphone neckband'],
            'split brands' => ['One Plus sound core', 'OnePlus soundcore'],
            'wi-fi' => ['Wi-Fi router', 'WiFi router'],
            'attached model number' => ['i phone17', 'iphone 17'],
            'short model codes stay whole' => ['s25 wh1000', 's25 wh1000'],
            'bangla digits' => ['iphone ১৭', 'iphone 17'],
            'units' => ['20,000 mah 65 watts 6 litre', '20000mah 65W 6L'],
            'thousands of mah' => ['20k mah power bank', '20000mah power bank'],
            'price question' => ['iphone 17 price in bangladesh?', 'iphone 17'],
            'bangla price question' => ['আইফোন ১৭ দাম কত', 'আইফোন 17'],
            'only a price word' => ['price', 'price'],
            'plural of a category word' => ['mini fans', 'mini fan'],
            'names ending in s stay whole' => ['airpods philips', 'airpods philips'],
            'search engine operators' => ['"air" -fryer', 'air fryer'],
            'short pro max names' => ['iphone15pm case', 'iphone 15 pro max case'],
            'other words stay apart' => ['air fryer one two', 'air fryer one two'],
        ];
    }

    #[DataProvider('usedDeviceSearches')]
    public function test_a_search_for_used_devices_is_told_apart(string $typed, ?string $expected): void
    {
        $this->assertSame($expected, ProductSearchText::usedDeviceQuery($typed));
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function usedDeviceSearches(): array
    {
        return [
            'only used' => ['Used', ''],
            'used model' => ['used iphone 13 pro', 'iphone 13 pro'],
            'second hand at the end' => ['iphone 12 second-hand price in bd', 'iphone 12'],
            '2nd hand' => ['2nd hand phone', 'phone'],
            'pre-owned' => ['pre-owned iphone', 'iphone'],
            'bangla' => ['পুরাতন আইফোন', 'আইফোন'],
            'a new one' => ['iphone 13', null],
            'part of another word' => ['unused focused', null],
        ];
    }

    public function test_a_glued_model_name_is_read_exactly_first_then_more_loosely(): void
    {
        $this->assertSame(['"galaxytabs6lite"', 'galaxytabs 6lite', 'galaxytabs 6lite ', 'galaxytabs6lite'], ProductSearchText::readings('galaxytabs6lite'));
        $this->assertSame('power bank "20000mah"', ProductSearchText::readings('power bank 20000 mah')[0]);
        $this->assertSame(['ora imo', 'ora imo ', 'oraimo'], ProductSearchText::readings('ora imo'));
    }

    public function test_neighbouring_words_are_joined_for_the_index(): void
    {
        $this->assertSame(['airfryer', 'airfryer5l', 'fryer5l'], ProductSearchText::joinedWords('Air Fryer - 5L'));
        $this->assertContains('iphone17promax', ProductSearchText::joinedWords('iPhone 17 Pro Max'));
        $this->assertSame([], ProductSearchText::joinedWords(null));
    }
}
