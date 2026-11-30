<?php

declare(strict_types=1);

namespace App\Models\Order;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The shop's delivery record for an online order, kept by the POS: courier tracking link and delivery note.
 */
class OrderConfirmation extends Model
{
    use SoftDeletes;
}
