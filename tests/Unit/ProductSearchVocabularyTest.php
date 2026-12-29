<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ProductSearchVocabulary;
use PHPUnit\Framework\TestCase;

class ProductSearchVocabularyTest extends TestCase
{
    public function test_products_get_the_words_for_their_category_and_brand(): void
    {
        $keywords = explode(', ', ProductSearchVocabulary::keywords('Handle Fan', 'SAMSUNG'));

        foreach (['hand fan', 'handfan', 'ফ্যান', 'samsang', 'স্যামসাং'] as $word) {
            $this->assertContains($word, $keywords);
        }
    }

    public function test_soundcore_products_are_also_found_by_anker(): void
    {
        $this->assertContains('anker', explode(', ', ProductSearchVocabulary::keywords(null, 'Soundcore')));
    }

    public function test_unlisted_categories_and_brands_have_no_extra_words(): void
    {
        $this->assertSame('', ProductSearchVocabulary::keywords('Something New', 'New Brand'));
        $this->assertSame('', ProductSearchVocabulary::keywords(null, null));
    }

    public function test_known_words_include_every_brand_word_in_lower_case(): void
    {
        $words = ProductSearchVocabulary::knownWords(['Seeed Studio']);

        foreach (['hoco', 'poco', 'mouse', 'seeed', 'studio', 'seeedstudio'] as $word) {
            $this->assertContains($word, $words);
        }
    }
}
