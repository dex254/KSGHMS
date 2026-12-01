<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\Campus;
use App\Models\HousekeepingDailyRecord;
use App\Models\User;
use App\Services\Records\Calculations;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HousekeepingDailyRecord>
 */
class HousekeepingDailyRecordFactory extends Factory
{
    use OperationalRecordStates;

    public function definition(): array
    {
        $total = 100;
        $oos = 10;
        $occupied = fake()->numberBetween(20, 90);

        return [
            'reference' => 'HKP-'.fake()->unique()->bothify('????-########'),
            'campus_id' => Campus::factory(),
            'reporting_date' => today(),
            'total_rooms' => $total,
            'rooms_out_of_service' => $oos,
            'rooms_occupied' => $occupied,
            'participant_rooms' => $occupied - 5,
            'staff_rooms' => 5,
            'status' => RecordStatus::Submitted,
            'created_by' => User::factory(),
        ] + Calculations::housekeeping($total, $oos, $occupied);
    }
}
