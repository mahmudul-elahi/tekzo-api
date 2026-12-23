<?php

declare(strict_types=1);

namespace Tests\Concerns;

/**
 * The refresh token table, built by its own migration. Create the contacts table first.
 */
trait BuildsRefreshTokenSchema
{
    protected function buildRefreshTokenSchema(): void
    {
        (require database_path('migrations/2026_12_24_080001_create_customer_refresh_tokens_table.php'))->up();
    }
}
