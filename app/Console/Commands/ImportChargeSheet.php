<?php

namespace App\Console\Commands;

use App\Enums\OperationalModule;
use App\Enums\PricingStatus;
use App\Models\PricingConfiguration;
use App\Models\User;
use App\Services\Pricing\ChargeSheet;
use App\Services\Pricing\PricingWorkflow;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

#[Signature('ksg:import-charge-sheet
    {--by= : Email of the pricing officer recorded as having configured the prices}
    {--from= : Effective start date (Y-m-d, today or later; default today)}
    {--campus=* : Campus code(s) to import, e.g. LK (default every charge-sheet campus)}
    {--module=* : Module(s) to import: catering, housekeeping, hospitality, conference (default all)}')]
#[Description('Create draft campus price lists from the KSG consolidated charge sheet for review, approval and activation')]
class ImportChargeSheet extends Command
{
    public function handle(ChargeSheet $sheet, PricingWorkflow $workflow): int
    {
        $user = User::where('email', mb_strtolower(trim((string) $this->option('by'))))->first();
        if (! $user || ! $user->is_active) {
            $this->error('Give the email of an active pricing officer with --by.');

            return self::FAILURE;
        }

        try {
            $from = $this->option('from') ? Carbon::createFromFormat('Y-m-d', $this->option('from'))->startOfDay() : today();
        } catch (\Throwable) {
            $this->error('--from must be a date in Y-m-d format.');

            return self::FAILURE;
        }
        if ($from->isBefore(today())) {
            $this->error('Prices cannot apply retroactively: --from must be today or later.');

            return self::FAILURE;
        }

        $modules = $this->option('module')
            ? array_map(fn (string $m) => OperationalModule::tryFrom($m) ?? throw new \InvalidArgumentException("Unknown module [{$m}]."), $this->option('module'))
            : OperationalModule::cases();
        $campuses = $sheet->campuses()->when($this->option('campus'), fn ($c) => $c->whereIn('code', array_map('strtoupper', $this->option('campus'))));

        if ($campuses->isEmpty()) {
            $this->error('No active charge-sheet campus matches.');

            return self::FAILURE;
        }

        $rows = [];
        foreach ($campuses as $campus) {
            foreach ($modules as $module) {
                $open = PricingConfiguration::query()->forCampusModule($campus->id, $module)
                    ->whereIn('status', [PricingStatus::Draft->value, PricingStatus::PendingApproval->value, PricingStatus::Approved->value, PricingStatus::Rejected->value])
                    ->value('reference');
                if ($open) {
                    $rows[] = [$campus->name, $module->label(), '—', 'Skipped: '.$open.' is still open'];

                    continue;
                }

                ['prices' => $prices, 'missing' => $missing] = $sheet->prices($campus, $module);

                try {
                    $configuration = $workflow->save(new PricingConfiguration, [
                        'campus_id' => $campus->id,
                        'module' => $module->value,
                        'effective_from' => $from->toDateString(),
                        'notes' => $sheet->notes($module),
                    ], $prices, $user, false);
                } catch (ValidationException $e) {
                    $rows[] = [$campus->name, $module->label(), '—', collect($e->errors())->flatten()->first()];

                    continue;
                }

                $rows[] = [$campus->name, $module->label(), $configuration->reference,
                    count($prices).' price(s)'.($missing ? '; no category for: '.implode(', ', $missing) : '')];
            }
        }

        $this->table(['Campus', 'Module', 'Draft', 'Result'], $rows);
        $this->info('Review each draft under Pricing Settings, then submit it for approval and activate it.');

        return self::SUCCESS;
    }
}
