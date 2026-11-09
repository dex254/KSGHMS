<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\Campus;
use App\Models\HospitalityRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HospitalityRecord>
 */
class HospitalityRecordFactory extends Factory
{
    use OperationalRecordStates;

    public function definition(): array
    {
        return [
            'reference' => 'HSP-'.fake()->unique()->bothify('????-########'),
            'campus_id' => Campus::factory(),
            'reporting_date' => today(),
            'service_type' => 'Reception',
            'service_description' => fake()->sentence(),
            'guests_served' => 10,
            'ksg_staff_served' => 5,
            'external_guests_served' => 3,
            'total_beneficiaries' => 18,
            'status' => RecordStatus::Submitted,
            'created_by' => User::factory(),
        ];
    }
}
