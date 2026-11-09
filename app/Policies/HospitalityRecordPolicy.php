<?php

namespace App\Policies;

use App\Enums\OperationalModule;

class HospitalityRecordPolicy extends OperationalRecordPolicy
{
    protected function module(): OperationalModule
    {
        return OperationalModule::Hospitality;
    }
}
