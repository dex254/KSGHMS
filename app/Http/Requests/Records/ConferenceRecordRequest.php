<?php

namespace App\Http\Requests\Records;

use App\Enums\ConferencePackage;
use App\Enums\ConferenceStatus;
use App\Enums\OperationalModule;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ConferenceRecordRequest extends OperationalRecordRequest
{
    public static function module(): OperationalModule
    {
        return OperationalModule::Conference;
    }

    public static function fieldRules(bool $submit): array
    {
        $required = $submit ? 'required' : 'nullable';
        $count = [$required, 'integer', 'min:0', 'max:1000000'];
        $optionalCount = ['nullable', 'integer', 'min:0', 'max:1000000'];

        return [
            'name' => ['required', 'string', 'max:255'],
            'organiser' => [$required, 'string', 'max:255'],
            'organising_department' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', Rule::exists('operational_categories', 'id')->where('module', 'conference')],
            'conference_package' => ['required', Rule::enum(ConferencePackage::class)],
            'description' => ['nullable', 'string', 'max:5000'],
            'start_date' => [$required, 'date'],
            'end_date' => [$required, 'date', 'after_or_equal:start_date'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'venue' => [$required, 'string', 'max:255'],
            'room' => ['nullable', 'string', 'max:255'],
            'ksg_participants' => $count,
            'external_participants' => $count,
            'accommodation_required' => ['boolean'],
            'rooms_required' => $optionalCount,
            'rooms_allocated' => $optionalCount,
            'facilities_required' => ['nullable', 'string', 'max:5000'],
            'additional_requirements' => ['nullable', 'string', 'max:5000'],
            'catering_required' => ['boolean'],
            'breakfast_count' => $optionalCount,
            'lunch_count' => $optionalCount,
            'dinner_count' => $optionalCount,
            'refreshments_count' => $optionalCount,
            'special_catering' => ['nullable', 'string', 'max:5000'],
            'conference_status' => ['required', Rule::enum(ConferenceStatus::class)],
            'comments' => ['nullable', 'string', 'max:5000'],
            'documents' => ['nullable', 'array', 'max:5'],
            'documents.*' => ['file', 'max:10240', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png'],
        ];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge([
            'accommodation_required' => $this->boolean('accommodation_required'),
            'catering_required' => $this->boolean('catering_required'),
            'conference_status' => $this->input('conference_status', ConferenceStatus::Planned->value),
            'conference_package' => $this->input('conference_package', ConferencePackage::FullDay->value),
        ]);
    }

    public static function consistencyErrors(array $data): array
    {
        $errors = [];

        if (! empty($data['start_date']) && ! empty($data['end_date']) && ! empty($data['start_time']) && ! empty($data['end_time'])
            && $data['start_date'] === $data['end_date'] && $data['end_time'] <= $data['start_time']) {
            $errors['end_time'] = 'The end time must be after the start time for a one-day conference.';
        }

        if (empty($data['accommodation_required']) && (self::int($data, 'rooms_required') > 0 || self::int($data, 'rooms_allocated') > 0)) {
            $errors['rooms_required'] = 'Tick "Accommodation required" to record room requirements.';
        }

        if (! empty($data['start_date']) && ! empty($data['end_date'])) {
            try {
                if (Carbon::parse($data['start_date'])->diffInDays(Carbon::parse($data['end_date'])) > 366) {
                    $errors['end_date'] = 'A conference cannot run for more than a year.';
                }
            } catch (\Throwable) {
                // Invalid dates are reported by the date rules.
            }
        }

        return $errors;
    }

    /** Conferences may be registered ahead of time. */
    protected function latestReportingDate(): string
    {
        return today()->addYear()->toDateString();
    }
}
