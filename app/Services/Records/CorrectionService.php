<?php

namespace App\Services\Records;

use App\Enums\CorrectionStatus;
use App\Enums\OperationalModule;
use App\Enums\RecordStatus;
use App\Http\Requests\Records\CateringRecordRequest;
use App\Http\Requests\Records\ConferenceRecordRequest;
use App\Http\Requests\Records\HospitalityRecordRequest;
use App\Http\Requests\Records\HousekeepingRecordRequest;
use App\Http\Requests\Records\OperationalRecordRequest;
use App\Models\CorrectionRequest;
use App\Models\RecordAmendment;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Notifier;
use App\Services\Pricing\PricingCalculator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Correction requests on locked records: request → approve/reject →
 * controlled amendment. Original values are preserved in both the
 * correction request and the amendment record; nothing is overwritten
 * without a trace.
 */
class CorrectionService
{
    public function __construct(
        private AuditLogger $audit,
        private Notifier $notifier,
        private ReferenceGenerator $references,
        private PricingCalculator $pricing,
    ) {}

    /**
     * @param  array<string, mixed>  $proposed  field => proposed value (only correctable fields)
     */
    public function request(Model $record, User $user, array $proposed, string $reason, ?string $explanation): CorrectionRequest
    {
        $module = OperationalModule::fromModel($record);

        if ($record->isEditable()) {
            throw ValidationException::withMessages(['reason' => 'This record can still be edited directly; a correction request is not needed.']);
        }
        if ($record->corrections()->whereIn('status', [CorrectionStatus::Pending->value, CorrectionStatus::Approved->value])->exists()) {
            throw ValidationException::withMessages(['reason' => 'A correction request for this record is already in progress.']);
        }

        $original = $record->correctableValues();
        $changes = collect($this->normalise($record, $proposed))
            ->only(array_keys($record::correctableFields()))
            ->filter(fn ($value, $field) => (string) $value !== (string) ($original[$field] ?? ''));

        if ($changes->isEmpty()) {
            throw ValidationException::withMessages(['proposed' => 'Enter at least one corrected value that differs from the original.']);
        }

        $this->validateValues($record, $changes->all());

        return DB::transaction(function () use ($record, $user, $module, $original, $changes, $reason, $explanation) {
            $correction = new CorrectionRequest;
            $correction->forceFill([
                'reference' => $this->references->forCorrection(),
                'record_type' => $record->getMorphClass(),
                'record_id' => $record->id,
                'record_reference' => $record->reference,
                'campus_id' => $record->campus_id,
                'module' => $module,
                'reporting_date' => $record->reporting_date,
                'original_values' => collect($original)->only($changes->keys())->all(),
                'proposed_values' => $changes->all(),
                'reason' => $reason,
                'explanation' => $explanation,
                'status' => CorrectionStatus::Pending,
                'requested_by' => $user->id,
                'requested_at' => now(),
                'previous_record_status' => $record->status->value,
            ])->save();

            $record->forceFill(['status' => RecordStatus::CorrectionRequested])->save();

            $this->audit->log('correction_requested', $module->value, $record, 'Requested correction '.$correction->reference,
                $correction->original_values, $correction->proposed_values, ['reason' => $reason, 'correction' => $correction->reference]);

            $this->notifier->toPermission('corrections.approve', $record->campus_id, 'correction_request',
                'Correction request '.$correction->reference,
                $user->name.' requested a correction to '.$record->reference.' ('.$record->campus->name.'): '.$reason,
                route('corrections.show', $correction), ['type' => 'correction', 'id' => $correction->id], except: $user);

            return $correction;
        });
    }

    public function approve(CorrectionRequest $correction, User $user, ?string $notes): void
    {
        $this->ensurePending($correction);

        DB::transaction(function () use ($correction, $user, $notes) {
            $correction->forceFill([
                'status' => CorrectionStatus::Approved,
                'decided_by' => $user->id,
                'decided_at' => now(),
                'decision_notes' => $notes,
            ])->save();

            $this->audit->log('correction_approved', $correction->module->value, $correction->record, 'Approved correction '.$correction->reference,
                context: array_filter(['notes' => $notes, 'correction' => $correction->reference]));

            $this->notifier->send($correction->requester, 'correction_approved',
                'Correction approved – '.$correction->reference,
                'Your correction to '.$correction->record_reference.' was approved by '.$user->name.'. You can now apply the amendment.',
                route('corrections.show', $correction), ['type' => 'correction', 'id' => $correction->id], mail: true);
        });
    }

    public function reject(CorrectionRequest $correction, User $user, string $notes): void
    {
        $this->ensurePending($correction);

        DB::transaction(function () use ($correction, $user, $notes) {
            $correction->forceFill([
                'status' => CorrectionStatus::Rejected,
                'decided_by' => $user->id,
                'decided_at' => now(),
                'decision_notes' => $notes,
            ])->save();

            // The record keeps its original values and stays locked.
            $record = $correction->record;
            $record->forceFill(['status' => RecordStatus::tryFrom((string) $correction->previous_record_status) ?? RecordStatus::Locked])->save();

            $this->audit->log('correction_rejected', $correction->module->value, $record, 'Rejected correction '.$correction->reference,
                context: ['reason' => $notes, 'correction' => $correction->reference]);

            $this->notifier->send($correction->requester, 'correction_rejected',
                'Correction rejected – '.$correction->reference,
                'Your correction to '.$correction->record_reference.' was rejected by '.$user->name.': '.$notes,
                route('corrections.show', $correction), ['type' => 'correction', 'id' => $correction->id], mail: true);
        });
    }

    /**
     * Apply an approved correction. The values may be adjusted by the
     * amending officer but only for the fields the approval covered.
     *
     * @param  array<string, mixed>  $values
     */
    public function applyAmendment(CorrectionRequest $correction, User $user, array $values): RecordAmendment
    {
        if ($correction->status !== CorrectionStatus::Approved) {
            throw ValidationException::withMessages(['values' => 'Only approved corrections can be applied.']);
        }

        $record = $correction->record;
        $fields = array_keys($correction->proposed_values);
        $values = $this->normalise($record, collect($values)->only($fields)->all()) + $correction->proposed_values;

        $this->validateValues($record, $values);

        return DB::transaction(function () use ($correction, $user, $record, $values, $fields) {
            $original = collect($record->correctableValues())->only($fields)->all();

            $record->fill($values);
            $record->recalculate();
            // Corrected quantities are priced with the unit prices frozen at submission.
            $this->pricing->apply($record);
            $record->forceFill([
                'status' => RecordStatus::Amended,
                'updated_by' => $user->id,
                'amended_at' => now(),
                'locked_at' => $record->locked_at ?? now(),
            ])->save();

            $amendment = new RecordAmendment;
            $amendment->forceFill([
                'record_type' => $record->getMorphClass(),
                'record_id' => $record->id,
                'correction_request_id' => $correction->id,
                'original_values' => $original,
                'amended_values' => collect($record->correctableValues())->only($fields)->all(),
                'approved_by' => $correction->decided_by,
                'approved_at' => $correction->decided_at,
                'amended_by' => $user->id,
                'amended_at' => now(),
            ])->save();

            $correction->forceFill(['status' => CorrectionStatus::Applied])->save();

            $this->audit->log('amended', $correction->module->value, $record, 'Applied amendment from '.$correction->reference,
                $original, $amendment->amended_values, ['correction' => $correction->reference, 'approved_by' => $correction->decider?->name]);

            if (! $correction->requester->is($user)) {
                $this->notifier->send($correction->requester, 'correction_approved',
                    'Amendment applied – '.$correction->record_reference,
                    $user->name.' applied the approved amendment '.$correction->reference.'.',
                    $record->url(), ['type' => $correction->module->value, 'id' => $record->id]);
            }

            return $amendment;
        });
    }

    /** Validate the record's values with the proposed changes applied. */
    private function validateValues(Model $record, array $changes): void
    {
        /** @var class-string<OperationalRecordRequest> $request */
        $request = match (OperationalModule::fromModel($record)) {
            OperationalModule::Catering => CateringRecordRequest::class,
            OperationalModule::Housekeeping => HousekeepingRecordRequest::class,
            OperationalModule::Hospitality => HospitalityRecordRequest::class,
            OperationalModule::Conference => ConferenceRecordRequest::class,
        };

        $data = array_merge($record->only(array_keys($request::fieldRules(true))), $record->correctableValues(), $changes);
        foreach ($data as $key => $value) {
            if ($value instanceof \BackedEnum) {
                $data[$key] = $value->value;
            } elseif ($value instanceof \DateTimeInterface) {
                $data[$key] = $value->format('Y-m-d');
            } elseif (is_bool($value)) {
                $data[$key] = (int) $value;
            }
        }
        if (isset($data['start_time'])) {
            $data['start_time'] = substr((string) $data['start_time'], 0, 5);
        }
        if (isset($data['end_time'])) {
            $data['end_time'] = substr((string) $data['end_time'], 0, 5);
        }

        $rules = collect($request::fieldRules(true))->only(array_keys($changes))->all();
        $validator = Validator::make($data, $rules);
        $validator->after(function ($v) use ($request, $data, $changes) {
            foreach ($request::consistencyErrors($data) as $field => $message) {
                $v->errors()->add(array_key_exists($field, $changes) ? "proposed.{$field}" : 'proposed', $message);
            }
        });

        if ($validator->fails()) {
            $errors = collect($validator->errors()->messages())
                ->mapWithKeys(fn ($messages, $key) => [str_starts_with($key, 'proposed') ? $key : "proposed.{$key}" => $messages]);
            throw ValidationException::withMessages($errors->all());
        }
    }

    /**
     * Numeric fields arrive as strings from forms; store them as numbers.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function normalise(Model $record, array $values): array
    {
        $numeric = $record->numericCorrectableFields();

        return collect($values)->map(fn ($value, $field) => in_array($field, $numeric, true) && is_numeric($value) ? $value + 0 : $value)->all();
    }

    private function ensurePending(CorrectionRequest $correction): void
    {
        if ($correction->status !== CorrectionStatus::Pending) {
            throw ValidationException::withMessages(['decision_notes' => 'This correction request has already been decided.']);
        }
    }
}
