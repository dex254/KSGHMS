<?php

namespace App\Services\Records;

use App\Models\Setting;
use Illuminate\Support\Carbon;

/**
 * The configured reporting deadline: a record for date D must be submitted
 * by (D + N days) at HH:MM, after which it is locked automatically.
 */
class RecordDeadline
{
    public function for(Carbon $reportingDate): Carbon
    {
        [$hour, $minute] = array_map('intval', explode(':', (string) Setting::get('records.deadline_time', '08:00')) + [1 => 0]);

        return $reportingDate->copy()
            ->startOfDay()
            ->addDays((int) Setting::get('records.deadline_days_after', 1))
            ->setTime($hour, $minute);
    }

    public function hasPassed(Carbon $reportingDate): bool
    {
        return now()->greaterThanOrEqualTo($this->for($reportingDate));
    }
}
