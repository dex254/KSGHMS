<?php

namespace App\Policies;

use App\Enums\OperationalModule;
use App\Enums\RecordStatus;
use App\Models\User;
use App\Policies\Concerns\ResolvesRoleCentre;
use Illuminate\Database\Eloquent\Model;

/**
 * Backend authorisation for catering, housekeeping, hospitality and
 * conference records, applied on every action regardless of what the
 * navigation shows.
 */
abstract class OperationalRecordPolicy
{
    use ResolvesRoleCentre;

    abstract protected function module(): OperationalModule;

    public function viewAny(User $user): bool
    {
        return (bool) $this->resolved($user)?->canAny([$this->module()->entryPermission(), 'campuses.view-all']);
    }

    public function view(User $user, Model $record): bool
    {
        $r = $this->resolved($user);
        if (! $r || ! $r->canAccessCampus($record->campus_id)) {
            return false;
        }

        return $r->hasAllCampusAccess() || $r->can('submissions.view') || $this->isOwn($user, $record);
    }

    public function create(User $user): bool
    {
        return (bool) $this->resolved($user)?->can($this->module()->entryPermission());
    }

    public function update(User $user, Model $record): bool
    {
        $r = $this->resolved($user);

        return $r !== null
            && $record->isEditable()
            && $r->can($record->module()->entryPermission())
            && $r->canAccessCampus($record->campus_id)
            && ($this->isOwn($user, $record) || $r->can('submissions.view') || $r->hasAllCampusAccess());
    }

    /** Discarding is only possible for one's own, never-submitted draft. */
    public function delete(User $user, Model $record): bool
    {
        return $record->status === RecordStatus::Draft && $record->submitted_at === null && $record->created_by === $user->id;
    }

    public function review(User $user, Model $record): bool
    {
        $r = $this->resolved($user);

        return (bool) $r?->can('records.review') && $r->canAccessCampus($record->campus_id)
            && in_array($record->status, [RecordStatus::Submitted, RecordStatus::Locked], true);
    }

    public function approve(User $user, Model $record): bool
    {
        $r = $this->resolved($user);

        return (bool) $r?->can('records.approve') && $r->canAccessCampus($record->campus_id)
            && in_array($record->status, [RecordStatus::Submitted, RecordStatus::UnderReview, RecordStatus::Locked], true);
    }

    public function requestCorrection(User $user, Model $record): bool
    {
        $r = $this->resolved($user);

        return (bool) $r?->can('corrections.request')
            && $r->canAccessCampus($record->campus_id)
            && ! $record->isEditable()
            && $record->status !== RecordStatus::CorrectionRequested
            && $record->status !== RecordStatus::Draft;
    }

    public function updateConferenceStatus(User $user, Model $record): bool
    {
        $r = $this->resolved($user);

        return (bool) $r?->can('conference.enter') && $r->canAccessCampus($record->campus_id) && $record->status !== RecordStatus::Draft;
    }

    private function isOwn(User $user, Model $record): bool
    {
        return in_array($user->id, [$record->created_by, $record->entered_by, $record->submitted_by, $record->responsible_staff_id], true);
    }
}
