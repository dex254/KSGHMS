<?php

namespace App\Http\Requests\Records;

use App\Enums\OperationalModule;
use App\Services\Auth\ResolvedRoleCentre;
use Illuminate\Validation\Rule;

class HospitalityRecordRequest extends OperationalRecordRequest
{
    public static function module(): OperationalModule
    {
        return OperationalModule::Hospitality;
    }

    public static function fieldRules(bool $submit): array
    {
        $count = [$submit ? 'required' : 'nullable', 'integer', 'min:0', 'max:1000000'];

        return [
            'category_id' => [$submit ? 'required' : 'nullable', 'integer', Rule::exists('operational_categories', 'id')->where('module', 'hospitality')],
            'service_type' => ['nullable', 'string', 'max:255'],
            'service_description' => [$submit ? 'required' : 'nullable', 'string', 'max:5000'],
            'guests_served' => $count,
            'ksg_staff_served' => $count,
            'external_guests_served' => $count,
            'event_nature' => ['nullable', 'string', 'max:255'],
            'resources_required' => ['nullable', 'string', 'max:5000'],
            'resources_utilised' => ['nullable', 'string', 'max:5000'],
            'additional_costs' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'duration_hours' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if (! app(ResolvedRoleCentre::class)->can('hospitality.costs')) {
            $this->request->remove('additional_costs');
        }
    }

    public function recordData(): array
    {
        $data = parent::recordData();

        if (! app(ResolvedRoleCentre::class)->can('hospitality.costs')) {
            unset($data['additional_costs']);
        }

        return $data;
    }
}
