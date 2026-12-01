<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a saved address is. A customer keeps at most one Home and one Office address,
 * and any number of Other addresses, each named by the customer.
 */
enum AddressType: string
{
    case Home = 'home';
    case Office = 'office';
    case Other = 'other';

    /**
     * Whether a customer may have only one address of this type.
     */
    public function isSingular(): bool
    {
        return $this !== self::Other;
    }

    /**
     * The label shown for Home and Office addresses; Other addresses carry the customer's own.
     */
    public function defaultLabel(): string
    {
        return match ($this) {
            self::Home => 'Home',
            self::Office => 'Office',
            self::Other => 'Other',
        };
    }
}
