<?php

namespace App\Services\Pricing;

use App\Enums\PricingStatus;
use App\Models\Campus;
use App\Models\PricingConfiguration;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Configure → submit → approve → activate for campus price lists. Every
 * step records the acting user and writes an audit entry in the same
 * transaction. Activation closes the list it replaces the day before the
 * new list takes effect, so each date has exactly one applicable price.
 */
class PricingWorkflow
{
    public function __construct(
        private AuditLogger $audit,
        private Notifier $notifier,
        private PriceCatalogue $catalogue,
    ) {}

    /**
     * Create or update a draft price list and its unit prices.
     *
     * @param  array{campus_id?: int, module?: string, effective_from: string, effective_to?: string|null, notes?: string|null}  $data
     * @param  array<string, array{unit_price: float|null, unit?: string|null}>  $prices  pricing key => price
     */
    public function save(PricingConfiguration $configuration, array $data, array $prices, User $user, bool $submit): PricingConfiguration
    {
        return DB::transaction(function () use ($configuration, $data, $prices, $user, $submit) {
            $isNew = ! $configuration->exists;
            $configuration->fill($data);

            if ($isNew) {
                $configuration->forceFill(['status' => PricingStatus::Draft, 'configured_by' => $user->id])->save();
                $campus = Campus::findOrFail($configuration->campus_id);
                $configuration->forceFill(['reference' => sprintf('PRC-%s-%s-%05d', $campus->code, $configuration->module->referencePrefix(), $configuration->id)])->save();
            } else {
                $this->ensureStatus($configuration, [PricingStatus::Draft, PricingStatus::Rejected], 'Only draft or returned price lists can be changed.');
                $configuration->forceFill(['status' => PricingStatus::Draft, 'updated_by' => $user->id])->save();
            }

            $old = $configuration->items()->pluck('unit_price', 'pricing_key')->map(fn ($p) => (float) $p)->all();
            $this->syncItems($configuration, $prices);
            $new = $configuration->items()->pluck('unit_price', 'pricing_key')->map(fn ($p) => (float) $p)->all();

            $this->audit->log($isNew ? 'pricing_created' : 'pricing_updated', 'pricing', $configuration,
                ($isNew ? 'Configured ' : 'Updated ').$configuration->displayTitle(), $isNew ? null : $old, $new);

            if ($submit) {
                $this->submit($configuration, $user);
            }

            return $configuration;
        });
    }

    public function submit(PricingConfiguration $configuration, User $user): void
    {
        $this->ensureStatus($configuration, [PricingStatus::Draft, PricingStatus::Rejected], 'Only draft price lists can be submitted for approval.');
        $this->ensureFuture($configuration);

        $configuration->forceFill([
            'status' => PricingStatus::PendingApproval,
            'submitted_by' => $user->id,
            'submitted_at' => now(),
            'rejected_by' => null,
            'rejected_at' => null,
            'rejection_reason' => null,
        ])->save();

        $this->audit->log('pricing_submitted', 'pricing', $configuration, 'Submitted '.$configuration->displayTitle().' for approval');

        $this->notifier->toPermission('pricing.approve', $configuration->campus_id, 'pricing_approval',
            'Pricing awaiting approval – '.$configuration->reference,
            $configuration->displayTitle().' from '.$configuration->effective_from->format('j M Y').' was submitted by '.$user->name.'.',
            $configuration->url(), ['type' => 'pricing', 'id' => $configuration->id, 'reference' => $configuration->reference], except: $user);
    }

    public function approve(PricingConfiguration $configuration, User $user, ?string $note = null): void
    {
        DB::transaction(function () use ($configuration, $user, $note) {
            $this->ensureStatus($configuration, [PricingStatus::PendingApproval], 'Only price lists awaiting approval can be approved.');
            $configuration->forceFill(['status' => PricingStatus::Approved, 'approved_by' => $user->id, 'approved_at' => now()])->save();
            $this->audit->log('pricing_approved', 'pricing', $configuration, 'Approved '.$configuration->displayTitle(), context: array_filter(['note' => $note]));
            $this->notifyConfigurer($configuration, $user, 'Pricing approved – '.$configuration->reference, 'was approved by '.$user->name.' and can now be activated.');
        });
    }

    public function reject(PricingConfiguration $configuration, User $user, string $reason): void
    {
        DB::transaction(function () use ($configuration, $user, $reason) {
            $this->ensureStatus($configuration, [PricingStatus::PendingApproval, PricingStatus::Approved], 'Only price lists awaiting approval or activation can be returned.');
            $configuration->forceFill([
                'status' => PricingStatus::Rejected,
                'rejected_by' => $user->id,
                'rejected_at' => now(),
                'rejection_reason' => $reason,
                'approved_by' => null,
                'approved_at' => null,
            ])->save();
            $this->audit->log('pricing_rejected', 'pricing', $configuration, 'Returned '.$configuration->displayTitle(), context: ['reason' => $reason]);
            $this->notifyConfigurer($configuration, $user, 'Pricing returned – '.$configuration->reference, 'was returned by '.$user->name.': '.$reason);
        });
    }

    /**
     * Put an approved list into effect from its start date. Lists already
     * active for the campus and module end the day before; scheduled lists
     * starting on or after it are replaced.
     */
    public function activate(PricingConfiguration $configuration, User $user): void
    {
        DB::transaction(function () use ($configuration, $user) {
            $configuration = PricingConfiguration::lockForUpdate()->findOrFail($configuration->id);
            $this->ensureStatus($configuration, [PricingStatus::Approved], 'Only approved price lists can be activated.');
            $this->ensureFuture($configuration);

            $start = $configuration->effective_from;
            $others = PricingConfiguration::query()
                ->forCampusModule($configuration->campus_id, $configuration->module)
                ->active()->whereKeyNot($configuration->id)
                ->lockForUpdate()->get();

            foreach ($others as $other) {
                if ($other->effective_from->greaterThanOrEqualTo($start)) {
                    $other->forceFill(['status' => PricingStatus::Superseded, 'replaced_by_id' => $configuration->id])->save();
                    $this->audit->log('pricing_superseded', 'pricing', $other, 'Replaced by '.$configuration->reference.' before taking effect');
                } elseif ($other->effective_to === null || $other->effective_to->greaterThanOrEqualTo($start)) {
                    $old = $other->effective_to?->toDateString();
                    $other->forceFill(['effective_to' => $start->copy()->subDay(), 'replaced_by_id' => $configuration->id])->save();
                    $this->audit->log('pricing_ended', 'pricing', $other, 'Ends '.$other->effective_to->format('j M Y').', replaced by '.$configuration->reference,
                        ['effective_to' => $old], ['effective_to' => $other->effective_to->toDateString()]);
                }
            }

            $configuration->forceFill(['status' => PricingStatus::Active, 'activated_by' => $user->id, 'activated_at' => now()])->save();
            $this->audit->log('pricing_activated', 'pricing', $configuration, 'Activated '.$configuration->displayTitle().' from '.$start->format('j M Y'));
            $this->notifyConfigurer($configuration, $user, 'Pricing activated – '.$configuration->reference, 'is active from '.$start->format('j M Y').'.');
        });
    }

    public function discard(PricingConfiguration $configuration): void
    {
        DB::transaction(function () use ($configuration) {
            $this->ensureStatus($configuration, [PricingStatus::Draft, PricingStatus::Rejected], 'Only draft price lists can be discarded.');
            $this->audit->log('pricing_discarded', 'pricing', $configuration, 'Discarded '.$configuration->displayTitle(),
                $configuration->items()->pluck('unit_price', 'pricing_key')->all());
            $configuration->delete();
        });
    }

    /** @param  array<string, array{unit_price: float|null, unit?: string|null}>  $prices */
    private function syncItems(PricingConfiguration $configuration, array $prices): void
    {
        $configuration->items()->delete();

        foreach ($this->catalogue->items($configuration->module) as $item) {
            $price = $prices[$item['key']]['unit_price'] ?? null;
            if ($price === null || $price === '') {
                continue;
            }
            $unit = $prices[$item['key']]['unit'] ?? null;
            $configuration->items()->create([
                'pricing_key' => $item['key'],
                'category_id' => $item['category_id'],
                'label' => $item['label'],
                'unit' => in_array($unit, $item['unit_options'], true) ? $unit : $item['unit'],
                'unit_price' => round((float) $price, 2),
            ]);
        }
        $configuration->unsetRelation('items');
    }

    private function ensureFuture(PricingConfiguration $configuration): void
    {
        if ($configuration->effective_from->isBefore(today())) {
            throw ValidationException::withMessages([
                'effective_from' => 'The effective start date has passed. Prices cannot apply retroactively; set a start date from today onwards.',
            ]);
        }
    }

    /** @param  array<int, PricingStatus>  $allowed */
    private function ensureStatus(PricingConfiguration $configuration, array $allowed, string $message): void
    {
        if (! in_array($configuration->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }

    private function notifyConfigurer(PricingConfiguration $configuration, User $actor, string $title, string $outcome): void
    {
        $this->notifier->send(array_filter([$configuration->configurer, $configuration->submitter]), 'pricing_decision', $title,
            $configuration->displayTitle().' ('.$configuration->reference.') '.$outcome,
            $configuration->url(), ['type' => 'pricing', 'id' => $configuration->id], except: $actor);
    }
}
