<?php

namespace Database\Factories;

use App\Enums\RecordStatus;

/**
 * States shared by the operational record factories.
 */
trait OperationalRecordStates
{
    public function draft(): static
    {
        return $this->state(fn () => ['status' => RecordStatus::Draft, 'submitted_by' => null, 'submitted_at' => null]);
    }

    public function locked(): static
    {
        return $this->state(fn () => ['status' => RecordStatus::Locked, 'submitted_at' => now()->subDay(), 'locked_at' => now()]);
    }

    public function late(): static
    {
        return $this->state(fn () => ['is_late' => true, 'submitted_at' => now()]);
    }
}
