<?php

namespace App\Http\Requests;

use App\Enums\OperationalModule;
use App\Models\PricingConfiguration;
use App\Services\Auth\ResolvedRoleCentre;
use App\Services\Pricing\PriceCatalogue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation for a campus price list. Drafts may leave prices blank;
 * submitting for approval requires every fixed price. Category prices are
 * optional and fall back to the module's default rate.
 */
class PricingConfigurationRequest extends FormRequest
{
    public function isCreating(): bool
    {
        return ! $this->route('pricing') instanceof PricingConfiguration;
    }

    public function submitting(): bool
    {
        return $this->input('intent') === 'submit';
    }

    public function module(): OperationalModule
    {
        return $this->isCreating()
            ? (OperationalModule::tryFrom((string) $this->input('module')) ?? OperationalModule::Catering)
            : $this->route('pricing')->module;
    }

    public function authorize(): bool
    {
        if (! $this->isCreating()) {
            return true; // authorised by the policy in the controller
        }

        $resolved = app(ResolvedRoleCentre::class);

        return $resolved->can('pricing.manage') && $resolved->canAccessCampus((int) $this->input('campus_id'));
    }

    public function rules(): array
    {
        $rules = [
            'intent' => ['required', Rule::in(['draft', 'submit'])],
            'effective_from' => ['required', 'date', 'after_or_equal:today'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'prices' => ['nullable', 'array'],
            'prices.*.unit' => ['nullable', Rule::in(array_keys(PriceCatalogue::UNITS))],
        ];

        if ($this->isCreating()) {
            $rules['campus_id'] = ['required', 'integer', Rule::exists('campuses', 'id')->where('is_active', true)];
            $rules['module'] = ['required', Rule::enum(OperationalModule::class)];
        }

        foreach (app(PriceCatalogue::class)->items($this->module()) as $item) {
            $rules['prices.'.$item['key'].'.unit_price'] = [
                $this->submitting() && $item['required'] ? 'required' : 'nullable',
                'numeric', 'min:0', 'max:99999999',
            ];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'effective_from.after_or_equal' => 'Prices cannot apply retroactively. Choose a start date from today onwards.',
            'effective_to.after_or_equal' => 'The end date must be on or after the start date.',
            'prices.*.unit_price.required' => 'Enter a price (0 if not charged) to submit for approval.',
            'prices.*.unit_price.min' => 'A price cannot be negative.',
            'prices.*.unit_price.numeric' => 'Enter the price as a number.',
        ];
    }

    /** @return array<string, mixed> */
    public function configurationData(): array
    {
        $fields = $this->isCreating() ? ['campus_id', 'module', 'effective_from', 'effective_to', 'notes'] : ['effective_from', 'effective_to', 'notes'];

        return collect($this->validated())->only($fields)->all();
    }

    /** @return array<string, array{unit_price: float|null, unit?: string|null}> */
    public function prices(): array
    {
        return $this->validated('prices') ?? [];
    }
}
