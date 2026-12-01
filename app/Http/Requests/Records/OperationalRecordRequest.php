<?php

namespace App\Http\Requests\Records;

use App\Enums\OperationalModule;
use App\Services\Auth\ResolvedRoleCentre;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Shared validation for the four operational forms. "Save as Draft" accepts
 * incomplete figures; "Submit" requires every mandatory field. Consistency
 * checks (impossible totals) run in both cases.
 */
abstract class OperationalRecordRequest extends FormRequest
{
    abstract public static function module(): OperationalModule;

    /** @return array<string, mixed> */
    abstract public static function fieldRules(bool $submit): array;

    /**
     * Cross-field checks on (possibly partial) data.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public static function consistencyErrors(array $data): array
    {
        return [];
    }

    public function submitting(): bool
    {
        return $this->input('intent') === 'submit';
    }

    public function isCreating(): bool
    {
        return $this->route()?->parameter('record') === null;
    }

    public function authorize(): bool
    {
        $resolved = app(ResolvedRoleCentre::class);

        if ($this->isCreating()) {
            return $resolved->can(static::module()->entryPermission())
                && $resolved->entryCampuses()->contains('id', (int) $this->input('campus_id'));
        }

        return true; // updates are authorised by the policy in the controller
    }

    /**
     * A record's responsible officer is whoever signed in to create it; it is
     * never chosen on the form, and edits by others keep the original officer.
     */
    protected function prepareForValidation(): void
    {
        if ($this->isCreating()) {
            $this->merge(['responsible_staff_id' => $this->user()->id]);
        } else {
            $this->request->remove('responsible_staff_id');
        }
    }

    public function rules(): array
    {
        $base = [
            'intent' => ['required', Rule::in(['draft', 'submit'])],
        ];

        if ($this->isCreating()) {
            $base['responsible_staff_id'] = ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)];
            $base['campus_id'] = ['required', 'integer', Rule::exists('campuses', 'id')->where('is_active', true)];
            $base['reporting_date'] = ['required', 'date', 'before_or_equal:'.$this->latestReportingDate()];
        }

        return $base + static::fieldRules($this->submitting());
    }

    protected function latestReportingDate(): string
    {
        return today()->toDateString();
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach (static::consistencyErrors($validator->getData()) as $field => $message) {
                $validator->errors()->add($field, $message);
            }
        }];
    }

    public function messages(): array
    {
        return [
            'reporting_date.before_or_equal' => 'The reporting date cannot be in the future.',
            '*.min' => 'This figure cannot be negative.',
            '*.required' => 'This field is required to submit the record.',
        ];
    }

    /**
     * Validated attributes that map onto the record model.
     *
     * @return array<string, mixed>
     */
    public function recordData(): array
    {
        $model = static::module()->modelClass();
        $fillable = (new $model)->getFillable();
        $data = collect($this->validated())->only($fillable);

        if (! $this->isCreating()) {
            $data = $data->except(['campus_id', 'reporting_date']);
        }

        return $data->map(fn ($v, $k) => $v === null && $this->isNumericField($k) ? 0 : $v)->all();
    }

    protected function isNumericField(string $field): bool
    {
        return collect(static::fieldRules(true)[$field] ?? [])->contains('integer');
    }

    /** Integer value from partial data, treating blanks as zero. */
    protected static function int(array $data, string $key): int
    {
        return (int) ($data[$key] ?? 0);
    }
}
