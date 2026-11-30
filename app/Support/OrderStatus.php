<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\StatusEnum;

/**
 * How an order's status is shown to customers: its label, colour, group and place in the delivery flow.
 */
class OrderStatus
{
    /**
     * The statuses an order moves through on its way to the customer, in order; the position is the step number.
     *
     * @var list<StatusEnum>
     */
    private const array FLOW = [
        StatusEnum::Pending,
        StatusEnum::Confirmed,
        StatusEnum::Approved,
        StatusEnum::Processing,
        StatusEnum::OnWay,
        StatusEnum::Complete,
    ];

    /**
     * Every status an order can have, flow first, then the ones outside it.
     *
     * @return list<array{id: int, key: string, label: string, color: string, group: string, is_final: bool, step: ?int}>
     */
    public static function all(): array
    {
        $statuses = [
            ...self::FLOW,
            StatusEnum::Hold,
            StatusEnum::Rejected,
            StatusEnum::Return,
            StatusEnum::Expired,
        ];

        return array_map(fn (StatusEnum $status) => self::describe($status), $statuses);
    }

    /**
     * One order status; a code the API does not know is reported as "unknown" instead of failing.
     *
     * @return array{id: int, key: string, label: string, color: string, group: string, is_final: bool, step: ?int}
     */
    public static function format(mixed $status): array
    {
        $known = StatusEnum::tryFrom((int) $status);

        if ($known === null) {
            return [
                'id' => (int) $status,
                'key' => 'unknown',
                'label' => 'Unknown',
                'color' => 'secondary',
                'group' => 'active',
                'is_final' => false,
                'step' => null,
            ];
        }

        return self::describe($known);
    }

    /**
     * @return array{id: int, key: string, label: string, color: string, group: string, is_final: bool, step: ?int}
     */
    private static function describe(StatusEnum $status): array
    {
        $group = match ($status) {
            StatusEnum::Complete => 'completed',
            StatusEnum::Rejected, StatusEnum::Expired => 'cancelled',
            StatusEnum::Return => 'returned',
            StatusEnum::Hold => 'on_hold',
            default => 'active',
        };

        $step = array_search($status, self::FLOW, true);

        return [
            'id' => $status->value,
            'key' => $status->name,
            'label' => match ($status) {
                StatusEnum::Pending => 'Order placed',
                StatusEnum::Confirmed => 'Confirmed',
                StatusEnum::Approved => 'Approved',
                StatusEnum::Processing => 'Processing',
                StatusEnum::OnWay => 'On the way',
                StatusEnum::Complete => 'Delivered',
                StatusEnum::Hold => 'On hold',
                StatusEnum::Rejected => 'Cancelled',
                StatusEnum::Return => 'Returned',
                StatusEnum::Expired => 'Expired',
                default => $status->name,
            },
            'color' => $status->color(),
            'group' => $group,
            'is_final' => in_array($group, ['completed', 'cancelled', 'returned'], true),
            'step' => $step === false ? null : $step + 1,
        ];
    }
}
