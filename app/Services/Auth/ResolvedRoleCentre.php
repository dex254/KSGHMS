<?php

namespace App\Services\Auth;

use App\Models\Campus;
use App\Models\Role;
use App\Models\RoleCentre;
use Illuminate\Support\Collection;

/**
 * Everything the application needs to know about where a signed-in
 * staff member belongs: their Role Centre, roles, effective permissions,
 * campuses and the modules they may open.
 */
final readonly class ResolvedRoleCentre
{
    /**
     * @param  Collection<int, Role>  $roles
     * @param  Collection<int, string>  $permissions
     * @param  Collection<int, Campus>  $campuses
     * @param  Collection<int, string>  $moduleKeys  union of modules of every role's Role Centre
     */
    public function __construct(
        public RoleCentre $roleCentre,
        public Collection $roles,
        public Collection $permissions,
        public Collection $campuses,
        public ?Campus $primaryCampus,
        public Collection $moduleKeys,
    ) {}

    public function isSuperAdmin(): bool
    {
        return $this->roles->contains('key', 'super-admin');
    }

    public function can(string $permission): bool
    {
        return $this->isSuperAdmin() || $this->permissions->contains($permission);
    }

    /** @param  array<int, string>  $permissions */
    public function canAny(array $permissions): bool
    {
        return $permissions === [] || collect($permissions)->contains(fn (string $p) => $this->can($p));
    }

    public function hasAllCampusAccess(): bool
    {
        return $this->can('campuses.view-all');
    }

    /**
     * Campus ids whose data the user may see; null means every campus.
     *
     * @return array<int>|null
     */
    public function accessibleCampusIds(): ?array
    {
        return $this->hasAllCampusAccess() ? null : $this->campuses->pluck('id')->all();
    }

    public function canAccessCampus(int $campusId): bool
    {
        return $this->hasAllCampusAccess() || $this->campuses->contains('id', $campusId);
    }

    /**
     * Campuses the user may enter records for. Management with all-campus
     * access may choose any active campus.
     *
     * @return Collection<int, Campus>
     */
    public function entryCampuses(): Collection
    {
        return $this->hasAllCampusAccess()
            ? Campus::active()->orderBy('name')->get()
            : $this->campuses;
    }

    /**
     * Modules from the user's Role Centres they hold permission for, in
     * registry order.
     *
     * @return Collection<string, array{key: string, label: string, route: string, group: ?string, permissions: array<int, string>}>
     */
    public function modules(): Collection
    {
        return collect(config('ksg.modules'))
            ->filter(fn (array $module, string $key) => $this->moduleKeys->contains($key) && $this->canAny($module['permissions']))
            ->map(fn (array $module, string $key) => ['key' => $key] + $module);
    }

    public function hasModule(string $key): bool
    {
        return $this->modules()->has($key);
    }

    /**
     * Navigation tabs: a single link, or a group with several links.
     *
     * @return Collection<int, array{label: string, items: Collection}>
     */
    public function navigation(): Collection
    {
        return $this->modules()
            ->reject(fn (array $m) => $m['hidden_in_nav'] ?? false)
            ->groupBy(fn (array $m) => $m['group'] ?? $m['label'])
            ->map(fn (Collection $items, string $label) => ['label' => $label, 'items' => $items->values()])
            ->values();
    }
}
