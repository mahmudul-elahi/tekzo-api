<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Support\Facades\Schema;

/**
 * The purchase tracking tables, built by their own migrations.
 */
trait BuildsConversionSchema
{
    protected function buildConversionSchema(): void
    {
        foreach (glob(database_path('migrations/2026_12_23_08000*.php')) ?: [] as $migration) {
            (require $migration)->up();
        }

        $this->assertTrue(Schema::hasTable('order_attributions') && Schema::hasTable('order_conversions'));
    }
}
