<?php

declare(strict_types=1);

namespace App\Models\Customer;

use App\Models\Contact\Contact;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $contact_id
 * @property string $family
 * @property int $access_token_id
 * @property Carbon $expires_at
 * @property ?Carbon $used_at
 * @property-read ?Contact $contact
 */
#[Fillable(['contact_id', 'family', 'token_hash', 'access_token_id', 'expires_at', 'used_at'])]
class CustomerRefreshToken extends Model
{
    use MassPrunable;

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function prunable(): Builder
    {
        return static::query()->where('expires_at', '<', now());
    }
}
