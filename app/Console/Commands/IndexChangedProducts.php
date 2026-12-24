<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Product\Product;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

/**
 * Products are added and switched on in the POS, which shares this database but writes to its
 * own search index, so this looks for them on a schedule instead of being called when it happens.
 */
class IndexChangedProducts extends Command
{
    /**
     * Longer than the time between two runs, so a late or missed run loses nothing.
     */
    private const int CHANGED_WITHIN_MINUTES = 10;

    protected $signature = 'app:index-changed-products';

    protected $description = 'Add recently saved products to the search index';

    public function handle(): void
    {
        Product::query()
            ->where('updated_at', '>=', now()->subMinutes(self::CHANGED_WITHIN_MINUTES))
            ->chunkById(500, fn (Collection $products) => (new Product)->queueMakeSearchable($products));
    }
}
