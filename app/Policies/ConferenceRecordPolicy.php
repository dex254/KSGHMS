<?php

namespace App\Policies;

use App\Enums\OperationalModule;

class ConferenceRecordPolicy extends OperationalRecordPolicy
{
    protected function module(): OperationalModule
    {
        return OperationalModule::Conference;
    }
}
