<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Conversion\OrderConversionService;
use Illuminate\Console\Command;

/**
 * Orders are cancelled and returned in the POS, which shares this database, so this looks for
 * them on a schedule instead of being called when it happens.
 */
class ReportRefundedOrders extends Command
{
    protected $signature = 'app:report-refunded-orders';

    protected $description = 'Report cancelled and returned orders as refunds to Google Analytics';

    public function handle(OrderConversionService $conversions): void
    {
        $this->info("Queued {$conversions->queueRefunds()} refund(s)");
    }
}
