<?php

namespace App\Policies;

use App\Enums\PricingStatus;
use App\Models\PricingConfiguration;
use App\Models\User;
use App\Policies\Concerns\ResolvesRoleCentre;

/**
 * Pricing is configured by holders of pricing.manage and approved and
 * activated by holders of pricing.approve. Approval needs a second person,
 * except for the Super Administrator.
 */
class PricingConfigurationPolicy
{
    use ResolvesRoleCentre;

    public function viewAny(User $user): bool
    {
        return (bool) $this->resolved($user)?->canAny(['pricing.view', 'pricing.manage', 'pricing.approve']);
    }

    public function view(User $user, PricingConfiguration $configuration): bool
    {
        return $this->viewAny($user) && (bool) $this->resolved($user)?->canAccessCampus($configuration->campus_id);
    }

    public function create(User $user): bool
    {
        return (bool) $this->resolved($user)?->can('pricing.manage');
    }

    public function update(User $user, PricingConfiguration $configuration): bool
    {
        return $configuration->status->isEditable() && $this->manages($user, $configuration);
    }

    public function delete(User $user, PricingConfiguration $configuration): bool
    {
        return $this->update($user, $configuration);
    }

    public function approve(User $user, PricingConfiguration $configuration): bool
    {
        $resolved = $this->resolved($user);

        return $configuration->status === PricingStatus::PendingApproval
            && $this->decides($user, $configuration)
            && ($configuration->configured_by !== $user->id || (bool) $resolved?->isSuperAdmin());
    }

    public function reject(User $user, PricingConfiguration $configuration): bool
    {
        return in_array($configuration->status, [PricingStatus::PendingApproval, PricingStatus::Approved], true)
            && $this->decides($user, $configuration);
    }

    public function activate(User $user, PricingConfiguration $configuration): bool
    {
        return $configuration->status === PricingStatus::Approved && $this->decides($user, $configuration);
    }

    private function manages(User $user, PricingConfiguration $configuration): bool
    {
        $resolved = $this->resolved($user);

        return (bool) $resolved?->can('pricing.manage') && $resolved->canAccessCampus($configuration->campus_id);
    }

    private function decides(User $user, PricingConfiguration $configuration): bool
    {
        $resolved = $this->resolved($user);

        return (bool) $resolved?->can('pricing.approve') && $resolved->canAccessCampus($configuration->campus_id);
    }
}
