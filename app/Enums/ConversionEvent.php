<?php

declare(strict_types=1);

namespace App\Enums;

enum ConversionEvent: string
{
    case Purchase = 'purchase';
    case Refund = 'refund';

    /**
     * The ID every platform receives. The browser tag sends the same one for a purchase, which
     * is how Meta and TikTok know the two copies are one order.
     */
    public function idFor(string $invoiceNumber): string
    {
        return "{$this->value}.{$invoiceNumber}";
    }
}
