<?php

namespace App\Http\Controllers\Operations;

use App\Enums\OperationalModule;
use App\Http\Requests\Records\HospitalityRecordRequest;
use App\Models\OperationalCategory;
use App\Services\Auth\ResolvedRoleCentre;
use Illuminate\Database\Eloquent\Model;

class HospitalityController extends OperationalRecordController
{
    protected function module(): OperationalModule
    {
        return OperationalModule::Hospitality;
    }

    protected function requestClass(): string
    {
        return HospitalityRecordRequest::class;
    }

    protected function formData(Model $record, ResolvedRoleCentre $resolved): array
    {
        return [
            'categories' => OperationalCategory::for(OperationalModule::Hospitality)->get(),
            'canRecordCosts' => $resolved->can('hospitality.costs'),
        ];
    }

    protected function showRelations(): array
    {
        return ['category'];
    }
}
