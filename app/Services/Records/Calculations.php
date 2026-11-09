<?php

namespace App\Services\Records;

use Illuminate\Support\Carbon;

/**
 * Centralised operational formulae, shared by forms, models and reports.
 */
class Calculations
{
    /**
     * Total KSG Staff = Paid + Unpaid; Total Participants = Total KSG Staff + Other.
     *
     * @return array{total_staff: int, total_participants: int}
     */
    public static function catering(int $paid, int $unpaid, int $other): array
    {
        $totalStaff = $paid + $unpaid;

        return ['total_staff' => $totalStaff, 'total_participants' => $totalStaff + $other];
    }

    /**
     * Available = Total − Out of service; Vacant = Available − Occupied;
     * Occupancy % = Occupied / Available × 100.
     *
     * @return array{available_rooms: int, vacant_rooms: int, occupancy_rate: float}
     */
    public static function housekeeping(int $total, int $outOfService, int $occupied): array
    {
        $available = max(0, $total - $outOfService);

        return [
            'available_rooms' => $available,
            'vacant_rooms' => max(0, $available - $occupied),
            'occupancy_rate' => self::percentage($occupied, $available),
        ];
    }

    public static function percentage(int|float $part, int|float $whole, int $precision = 2): float
    {
        return $whole > 0 ? round($part / $whole * 100, $precision) : 0.0;
    }

    public static function sum(mixed ...$values): int
    {
        return array_sum(array_map(fn ($v) => (int) $v, $values));
    }

    /** Inclusive number of days between two dates (0 when incomplete). */
    public static function days(?Carbon $start, ?Carbon $end): int
    {
        if (! $start || ! $end || $end->lt($start)) {
            return 0;
        }

        return (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;
    }
}
