<?php

declare(strict_types=1);

namespace App\Models\Sale;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Goods a customer brought back to a shop, recorded by the POS.
 */
class SaleReturn extends Model
{
    use SoftDeletes;
}
