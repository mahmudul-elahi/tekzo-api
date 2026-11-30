<?php

declare(strict_types=1);

namespace App\Enums;

enum StatusEnum: int
{
    case Inactive = 0;
    case Active = 1;
    case Pending = 2;
    case Rejected = 3;
    case Approved = 4;
    case Processing = 5;
    case OnWay = 6;
    case Complete = 7;
    case Replied = 8;
    case Return = 9;
    case Outlet = 10;
    case Bannar = 11;

    /**
     * Codes 12 to 14 are written by the POS (salamat-pos), so they must keep its meaning.
     */
    case Expired = 12;

    case Confirmed = 13;

    case Hold = 14;

    /**
     * The status name and colour shown for a stored status code. A code this enum does not know
     * (one the POS added later, say) is shown as "Unknown" instead of failing the whole response.
     *
     * @return array{name: string, color: string}
     */
    public static function summary(mixed $value): array
    {
        $status = self::tryFrom((int) $value);

        return [
            'name' => $status?->name ?? 'Unknown',
            'color' => $status?->color() ?? 'secondary',
        ];
    }

    public function color(): string
    {
        return match ($this) {
            self::Inactive => 'secondary',   // gray
            self::Active => 'primary',       // blue
            self::Pending => 'warning',      // yellow
            self::Rejected => 'danger',      // red
            self::Approved => 'success',     // green
            self::Processing => 'info',      // cyan/blue
            self::OnWay => 'info',           // cyan/blue
            self::Complete => 'success',     // green
            self::Replied => 'primary',      // blue
            self::Return => 'danger',        // red
            self::Outlet => 'secondary',     // gray
            self::Bannar => 'primary',       // blue
            self::Expired => 'danger',       // red
            self::Confirmed => 'info',       // cyan/blue - between Pending and Approved
            self::Hold => 'dark',            // dark gray - paused out of the normal flow
        };
    }
}
