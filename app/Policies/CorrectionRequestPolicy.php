<?php

namespace App\Policies;

use App\Enums\CorrectionStatus;
use App\Models\CorrectionRequest;
use App\Models\User;
use App\Policies\Concerns\ResolvesRoleCentre;

class CorrectionRequestPolicy
{
    use ResolvesRoleCentre;

    public function view(User $user, CorrectionRequest $correction): bool
    {
        $r = $this->resolved($user);

        return $r !== null && $r->canAccessCampus($correction->campus_id)
            && ($correction->requested_by === $user->id || $r->canAny(['corrections.approve', 'submissions.view']));
    }

    /** Officers decide on others' requests, never their own. */
    public function decide(User $user, CorrectionRequest $correction): bool
    {
        $r = $this->resolved($user);

        return (bool) $r?->can('corrections.approve')
            && $r->canAccessCampus($correction->campus_id)
            && $correction->status === CorrectionStatus::Pending
            && $correction->requested_by !== $user->id;
    }

    public function apply(User $user, CorrectionRequest $correction): bool
    {
        $r = $this->resolved($user);

        return $r !== null && $correction->status === CorrectionStatus::Approved
            && $r->canAccessCampus($correction->campus_id)
            && ($correction->requested_by === $user->id || $r->can('corrections.approve'));
    }
}
