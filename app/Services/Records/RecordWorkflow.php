<?php

namespace App\Services\Records;

use App\Enums\OperationalModule;
use App\Enums\RecordStatus;
use App\Models\Campus;
use App\Models\Setting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Notifier;
use App\Services\Pricing\PricingCalculator;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saving, submitting, reviewing, approving, rejecting and locking of
 * operational records. Every step records the acting user from the session
 * and writes an audit entry inside the same database transaction.
 */
class RecordWorkflow
{
    public function __construct(
        private AuditLogger $audit,
        private Notifier $notifier,
        private ReferenceGenerator $references,
        private RecordDeadline $deadline,
        private PricingCalculator $pricing,
    ) {}

    /**
     * Create or update a record. $children persists related rows (category
     * breakdowns) after the record itself is saved.
     *
     * @param  array<string, mixed>  $data
     * @param  Closure(Model): void|null  $children
     */
    public function save(Model $record, array $data, User $user, bool $submit, ?Closure $children = null): Model
    {
        return DB::transaction(function () use ($record, $data, $user, $submit, $children) {
            $module = OperationalModule::fromModel($record);
            $isNew = ! $record->exists;

            $record->fill($data);
            $record->responsible_staff_id ??= $user->id;
            $record->recalculate();

            if ($isNew) {
                $campus = Campus::findOrFail($record->campus_id);
                $this->guardDuplicate($module, $record);
                $record->forceFill([
                    'reference' => $this->references->next($module, $campus, $record->reporting_date),
                    'status' => RecordStatus::Draft,
                    'created_by' => $user->id,
                    'entered_by' => $user->id,
                    'entered_at' => now(),
                ]);
                $record->save();
                $this->audit->log('created', $module->value, $record, 'Created '.$record->displayTitle(), null, $this->snapshot($record));
            } else {
                if ($record->status === RecordStatus::Rejected) {
                    $record->status = RecordStatus::Draft;
                }
                [$old, $new] = $this->audit->diff($record);
                $record->updated_by = $user->id;
                $record->save();
                if ($old) {
                    $this->audit->log('updated', $module->value, $record, 'Updated '.$record->displayTitle(), $old, $new);
                }
            }

            if ($children) {
                $children($record);
            }

            // Projected amounts follow the campus's approved prices for the
            // record's date; submitted records keep the prices they were given.
            $this->pricing->apply($record);
            $record->save();

            // Only drafts (including returned records) are submitted; editing an
            // already-submitted record keeps its original submitter.
            if ($submit && $record->status === RecordStatus::Draft) {
                $this->guardPriced($record);
                $this->submit($record, $user);
            } elseif ($record->status === RecordStatus::Draft) {
                $this->audit->log('draft_saved', $module->value, $record, 'Saved draft');
            }

            return $record;
        });
    }

    public function submit(Model $record, User $user): void
    {
        $module = OperationalModule::fromModel($record);

        $record->forceFill([
            'status' => RecordStatus::Submitted,
            'submitted_by' => $user->id,
            'submitted_at' => now(),
            'prices_frozen_at' => $record->prices_frozen_at ?? now(),
            'is_late' => $this->deadline->hasPassed($record->reporting_date),
            'rejected_by' => null,
            'rejected_at' => null,
            'rejection_reason' => null,
        ])->save();

        $this->audit->log('submitted', $module->value, $record, 'Submitted '.$record->displayTitle().($record->is_late ? ' (late)' : ''));

        $campus = $record->campus;
        $this->notifier->toPermission(
            'records.review', $record->campus_id, 'report_received',
            $module->label().' report received – '.$campus->name,
            $record->displayTitle().' ('.$record->reference.') was submitted by '.$user->name.'.',
            $record->url(), ['type' => $module->value, 'id' => $record->id, 'reference' => $record->reference],
            except: $user,
        );

        if ($this->approvalRequired($module)) {
            $this->notifier->toPermission(
                'records.approve', $record->campus_id, 'approval_required',
                'Approval required – '.$record->reference,
                $record->displayTitle().' at '.$campus->name.' is awaiting approval.',
                $record->url(), ['type' => $module->value, 'id' => $record->id], except: $user,
            );
        }
    }

    public function review(Model $record, User $user, ?string $note = null): void
    {
        DB::transaction(function () use ($record, $user, $note) {
            $this->ensureStatus($record, [RecordStatus::Submitted, RecordStatus::Locked], 'Only submitted records can be reviewed.');
            $record->forceFill(['status' => RecordStatus::UnderReview, 'reviewed_by' => $user->id, 'reviewed_at' => now()])->save();
            $this->audit->log('reviewed', $record->module()->value, $record, 'Reviewed record', context: array_filter(['note' => $note]));
        });
    }

    public function approve(Model $record, User $user, ?string $note = null): void
    {
        DB::transaction(function () use ($record, $user, $note) {
            $this->ensureStatus($record, [RecordStatus::Submitted, RecordStatus::UnderReview, RecordStatus::Locked], 'Only submitted records can be approved.');
            $record->forceFill([
                'status' => RecordStatus::Approved,
                'reviewed_by' => $record->reviewed_by ?? $user->id,
                'reviewed_at' => $record->reviewed_at ?? now(),
                'approved_by' => $user->id,
                'approved_at' => now(),
            ])->save();
            $this->audit->log('approved', $record->module()->value, $record, 'Approved record', context: array_filter(['note' => $note]));
        });
    }

    public function reject(Model $record, User $user, string $reason): void
    {
        DB::transaction(function () use ($record, $user, $reason) {
            $this->ensureStatus($record, [RecordStatus::Submitted, RecordStatus::UnderReview, RecordStatus::Locked], 'Only submitted records can be rejected.');
            $record->forceFill([
                'status' => RecordStatus::Rejected,
                'reviewed_by' => $record->reviewed_by ?? $user->id,
                'reviewed_at' => $record->reviewed_at ?? now(),
                'rejected_by' => $user->id,
                'rejected_at' => now(),
                'rejection_reason' => $reason,
                // A returned record must be correctable by the campus.
                'locked_at' => null,
            ])->save();
            $this->audit->log('rejected', $record->module()->value, $record, 'Rejected record', context: ['reason' => $reason]);

            $this->notifier->send(
                array_filter([$record->submitter, $record->creator]), 'record_rejected',
                'Record returned – '.$record->reference,
                $record->displayTitle().' was returned by '.$user->name.': '.$reason,
                $record->url(), ['type' => $record->module()->value, 'id' => $record->id], except: $user,
            );
        });
    }

    /**
     * Lock submitted records whose reporting deadline has passed.
     *
     * @return int number of records locked
     */
    public function lockOverdue(): int
    {
        $locked = 0;

        foreach (OperationalModule::cases() as $module) {
            $class = $module->modelClass();
            $class::query()
                ->whereNull('locked_at')
                ->whereIn('status', [RecordStatus::Submitted->value, RecordStatus::UnderReview->value, RecordStatus::Approved->value])
                ->where('reporting_date', '<=', today()->toDateString())
                ->with('campus')
                ->chunkById(200, function ($records) use (&$locked) {
                    foreach ($records as $record) {
                        if (! $this->deadline->hasPassed($record->reporting_date)) {
                            continue;
                        }
                        DB::transaction(function () use ($record) {
                            $record->forceFill([
                                'locked_at' => now(),
                                'status' => $record->status === RecordStatus::Submitted ? RecordStatus::Locked : $record->status,
                            ])->save();
                            $this->audit->log('locked', $record->module()->value, $record, 'Locked automatically after the reporting deadline');
                        });
                        $locked++;
                    }
                });
        }

        return $locked;
    }

    public function approvalRequired(OperationalModule $module): bool
    {
        return (bool) Setting::get('approval.'.$module->value, false);
    }

    /** @return array<string, mixed> */
    public function snapshot(Model $record): array
    {
        return collect($record->attributesToArray())
            ->except(['id', 'created_at', 'updated_at'])
            ->all();
    }

    /**
     * Submitted records keep the amounts they are submitted with, so when the
     * institution requires priced records a record no price list applies to
     * cannot be submitted (it can still be saved as a draft).
     */
    private function guardPriced(Model $record): void
    {
        if (! $this->pricingRequired() || $record->pricing_snapshot) {
            return;
        }

        throw ValidationException::withMessages([
            'pricing' => 'No active prices apply to '.$record->campus->name.' on this date, so the amounts for this record cannot be calculated. Save it as a draft and submit it once the campus prices have been approved and activated.',
        ]);
    }

    public function pricingRequired(): bool
    {
        return (bool) Setting::get('pricing.require_for_submission');
    }

    private function guardDuplicate(OperationalModule $module, Model $record): void
    {
        if (! $module->isDailyReport()) {
            return;
        }

        $exists = $record->newQuery()
            ->where('campus_id', $record->campus_id)
            ->whereDate('reporting_date', $record->reporting_date)
            ->lockForUpdate()
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'reporting_date' => 'A '.$module->value.' report already exists for this campus and date. Open the existing report instead; changes to a locked report need an approved correction.',
            ]);
        }
    }

    /** @param  array<int, RecordStatus>  $allowed */
    private function ensureStatus(Model $record, array $allowed, string $message): void
    {
        if (! in_array($record->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }
}
