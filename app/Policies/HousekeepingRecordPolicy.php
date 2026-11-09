<?php

namespace App\Policies;

use App\Enums\OperationalModule;

class HousekeepingRecordPolicy extends OperationalRecordPolicy
{
    protected function module(): OperationalModule
    {
        return OperationalModule::Housekeeping;
    }
}
