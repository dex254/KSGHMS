<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\Campus;
use App\Models\CateringDailyRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CateringDailyRecord>
 */
class CateringDailyRecordFactory extends Factory
{
    use OperationalRecordStates;

    public function definition(): array
    {
        $paid = fake()->numberBetween(10, 80);
        $unpaid = fake()->numberBetween(0, 20);
        $other = fake()->numberBetween(0, 100);

        return [
            'reference' => 'CAT-'.fake()->unique()->bothify('????-########'),
            'campus_id' => Campus::factory(),
            'reporting_date' => today(),
            'paid_staff' => $paid,
            'unpaid_staff' => $unpaid,
            'total_staff' => $paid + $unpaid,
            'other_participants' => $other,
            'total_participants' => $paid + $unpaid + $other,
            'status' => RecordStatus::Submitted,
            'created_by' => User::factory(),
        ];
    }
}
