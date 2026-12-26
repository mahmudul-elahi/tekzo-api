<?php

declare(strict_types=1);

namespace App\Models\Offer;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string|null $mobile_banner Added by a POS migration, so it is not in this project's own.
 */
class Offer extends Model
{
    public function offerProducts()
    {
        return $this->hasMany(OfferProduct::class, 'offer_id', 'id');
    }
}
