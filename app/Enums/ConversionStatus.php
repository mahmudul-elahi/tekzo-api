<?php

declare(strict_types=1);

namespace App\Enums;

enum ConversionStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Failed = 'failed';
    /** Not sent, because the customer refused tracking. */
    case Skipped = 'skipped';
}
