<?php

namespace App\Support;

/**
 * Bridges the way customers type product words ("airfryer", "ear buds", "iphone17promax")
 * and the way product names write them ("Air Fryer", "Earbuds", "iPhone 17 Pro Max").
 */
final class ProductSearchText
{
    private const int MAX_JOINED_WORDS = 5;

    /**
     * Two-word spellings of words the catalogue writes as one.
     */
    private const array ONE_WORD_SPELLINGS = [
        '/\bi\K\s+(?=(?:phone|pad|mac|pod)s?\d*\b)/iu',
        '/\bair\K\s+(?=(?:pods?|tags?)\b)/iu',
        '/\bmac\K\s+(?=book)/iu',
        '/\bear\K[\s-]+(?=(?:buds?|phones?)\b)/iu',
        '/\bhead\K[\s-]+(?=(?:phones?|sets?)\b)/iu',
        '/\bneck\K[\s-]+(?=bands?\b)/iu',
        '/\bone\K\s+(?=plus\b)/iu',
        '/\breal\K\s+(?=me\b)/iu',
        '/\bsound\K\s+(?=(?:core|peats)\b)/iu',
        '/\bwi\K[\s-]+(?=fi\b)/iu',
    ];

    /**
     * Words after the product a customer is looking for, as in "iphone 17 price in bangladesh".
     */
    private const string TRAILING_WORDS = '/(?<=\S)[\s?.!,]+(?:price|prices|dam|daam|koto|taka|in|bd|bangladesh|dhaka|buy|online|দাম|মূল্য|কত|টাকা|বাংলাদেশ|বাংলাদেশে)[\s?.!]*$/iu';

    /**
     * Words that ask for a used device instead of a new one.
     */
    private const string USED_WORDS = '/(?<![\p{L}\p{M}\p{N}])(?:used|pre[\s-]?owned|(?:second|2nd)[\s-]?hand|refurb(?:ished)?|purano|puraton|পুরাতন|পুরানো|ব্যবহৃত|সেকেন্ড\s?হ্যান্ড)(?![\p{L}\p{M}\p{N}])/iu';

    /**
     * What is left of a search for used devices ("used iphone 13" gives "iphone 13", "used" an
     * empty string), or null when the search doesn't ask for used ones.
     */
    public static function usedDeviceQuery(string $query): ?string
    {
        $rest = preg_replace(self::USED_WORDS, ' ', self::clean($query), count: $found);

        return $rest === null || $found === 0 ? null : trim(preg_replace('/\s+/u', ' ', $rest) ?? $rest);
    }

    /**
     * Join split spellings, set model numbers apart ("iphone17" is "iphone 17"), write numbers
     * the way product names do ("20,000 mah" is "20000mah", "১৭" is "17") and drop the plural
     * of words customers use for a category ("fans").
     */
    public static function normalize(string $query): string
    {
        $query = self::clean($query);

        // As one word, "iphone17" is a two-letter typo of "iphone" and would find every iPhone
        $query = preg_replace('/[a-z]{4}\K(?=\d)/i', ' ', $query) ?? $query;

        return preg_replace_callback('/\b([a-z]{3,})s\b/i', fn (array $word): string => self::isPluralOfKnownWord($word[0], $word[1]) ? $word[1] : $word[0], $query) ?? $query;
    }

    /**
     * Ways to read a search, best first; the later ones are for when the earlier find nothing:
     * "iphone17" as one exact word, then as two; finished words only; as typed; as one word ("ora imo").
     *
     * @return array<int, string>
     */
    public static function readings(string $query): array
    {
        $clean = self::clean($query);
        $normalized = self::normalize($query);

        // Meilisearch takes the last word as unfinished and never ignores it as a stop word;
        // a trailing space marks it as finished. Quotes turn typo tolerance off, so "xiaomis200" does not find every Xiaomi
        // and "20000mah" does not find 10000mAh
        return array_values(array_unique([
            preg_replace('/(?<!\S)(?:[a-z]{4,}\d|\d{4,})[a-z0-9]*(?!\S)/i', '"$0"', $clean) ?? $clean,
            $normalized,
            $normalized.' ',
            $clean,
            str_replace([' ', '-'], '', $normalized),
        ]));
    }

    private static function clean(string $query): string
    {
        $query = strtr(mb_scrub($query, 'UTF-8'), [
            '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
            '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
        ]);

        // The search engine reads quotes as "exactly this" and "-word" as "without this word"
        $query = preg_replace('/"|(?<!\S)-+/', ' ', $query) ?? $query;
        $query = preg_replace(self::ONE_WORD_SPELLINGS, '', $query) ?? $query;
        $query = preg_replace('/\biphone\s*\d{2}\Kpm\b/i', ' pro max', $query) ?? $query;
        $query = preg_replace(['/\d\K,(?=\d{3}\b|\d{3}\D)/', '/\d\K\s+(?=(?:mah|wh)\b)/i', '/(\d)\s*(?:watts?|w)\b/i', '/(\d)\s*(?:lit(?:er|re)s?|ltr)\b/i', '/\b(\d+)k\s*mah\b/i'], ['', '', '$1W', '$1L', '${1}000mah'], $query) ?? $query;

        do {
            $query = preg_replace(self::TRAILING_WORDS, '', $query, count: $removed) ?? $query;
        } while ($removed);

        return trim(preg_replace('/\s+/u', ' ', $query) ?? $query);
    }

    private static function isPluralOfKnownWord(string $plural, string $singular): bool
    {
        static $known = null;
        $known ??= array_flip(ProductSearchVocabulary::knownWords());

        return isset($known[strtolower($singular)]) && ! isset($known[strtolower($plural)]);
    }

    /**
     * Neighbouring words written as one, for the search index:
     * "Air Fryer 5L" gives "airfryer", "airfryer5l" and "fryer5l".
     *
     * @return array<int, string>
     */
    public static function joinedWords(?string $text): array
    {
        $words = preg_split('/[^a-z0-9]+/', strtolower($text ?? ''), flags: PREG_SPLIT_NO_EMPTY);
        $joined = [];

        foreach (array_keys($words) as $start) {
            for ($length = 2; $length <= self::MAX_JOINED_WORDS && $start + $length <= count($words); $length++) {
                $joined[] = implode('', array_slice($words, $start, $length));
            }
        }

        return array_values(array_unique($joined));
    }
}
