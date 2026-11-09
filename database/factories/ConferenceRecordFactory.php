<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\Campus;
use App\Models\ConferenceRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConferenceRecord>
 */
class ConferenceRecordFactory extends Factory
{
    use OperationalRecordStates;

    public function definition(): array
    {
        return [
            'reference' => 'CNF-'.fake()->unique()->bothify('????-########'),
            'campus_id' => Campus::factory(),
            'reporting_date' => today(),
            'name' => fake()->catchPhrase().' Conference',
            'organiser' => fake()->name(),
            'start_date' => today(),
            'end_date' => today()->addDays(2),
            'number_of_days' => 3,
            'venue' => 'Main Hall',
            'ksg_participants' => 20,
            'external_participants' => 30,
            'total_participants' => 50,
            'conference_status' => 'confirmed',
            'status' => RecordStatus::Submitted,
            'created_by' => User::factory(),
        ];
    }
}
