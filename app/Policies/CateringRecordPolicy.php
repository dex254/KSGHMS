<?php

namespace App\Policies;

use App\Enums\OperationalModule;

class CateringRecordPolicy extends OperationalRecordPolicy
{
    protected function module(): OperationalModule
    {
        return OperationalModule::Catering;
    }
}
