<?php

namespace Database\Factories;

use App\Enums\OperationalModule;
use App\Enums\PricingStatus;
use App\Models\Campus;
use App\Models\PricingConfiguration;
use App\Models\User;
use App\Services\Pricing\PriceCatalogue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PricingConfiguration>
 */
class PricingConfigurationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'reference' => 'PRC-'.fake()->unique()->bothify('????-#####'),
            'campus_id' => Campus::factory(),
            'module' => OperationalModule::Catering,
            'effective_from' => today(),
            'effective_to' => null,
            'status' => PricingStatus::Draft,
            'configured_by' => User::factory(),
        ];
    }

    public function forModule(OperationalModule $module): static
    {
        return $this->state(fn () => ['module' => $module]);
    }

    public function pending(): static
    {
        return $this->state(fn () => ['status' => PricingStatus::PendingApproval, 'submitted_at' => now()]);
    }

    /** An activated list, in effect from its start date. */
    public function active(): static
    {
        return $this->state(fn () => ['status' => PricingStatus::Active, 'approved_at' => now(), 'activated_at' => now()]);
    }

    /**
     * Unit prices by pricing key; labels and units come from the catalogue.
     *
     * @param  array<string, float|int>  $prices
     */
    public function withPrices(array $prices): static
    {
        return $this->afterCreating(function (PricingConfiguration $configuration) use ($prices) {
            $items = app(PriceCatalogue::class)->items($configuration->module)->keyBy('key');
            foreach ($prices as $key => $price) {
                $configuration->items()->create([
                    'pricing_key' => $key,
                    'category_id' => $items[$key]['category_id'] ?? null,
                    'label' => $items[$key]['label'] ?? $key,
                    'unit' => $items[$key]['unit'] ?? 'per_person',
                    'unit_price' => $price,
                ]);
            }
        });
    }
}
