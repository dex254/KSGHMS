<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds staff by permission and campus, for notifications and reminders.
 */
class StaffDirectory
{
    /**
     * Active staff holding the permission (through a role, an individual
     * grant, or super-admin). When a campus is given, only staff assigned to
     * it or holding all-campus access are returned.
     *
     * @return Collection<int, User>
     */
    public function withPermission(string $permission, ?int $campusId = null): Collection
    {
        return User::query()
            ->active()
            ->where(fn (Builder $q) => $this->holding($q, $permission))
            ->when($campusId, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->whereHas('campuses', fn (Builder $c) => $c->where('campuses.id', $campusId))
                ->orWhere(fn (Builder $q) => $this->holding($q, 'campuses.view-all'))))
            ->get();
    }

    /** @param  array<int, string>  $roleKeys */
    public function withRoles(array $roleKeys): Collection
    {
        return User::query()->active()
            ->whereHas('roles', fn (Builder $q) => $q->whereIn('key', $roleKeys)->where('roles.is_active', true))
            ->get();
    }

    private function holding(Builder $query, string $permission): void
    {
        $query
            ->whereHas('roles', fn (Builder $r) => $r->where('roles.is_active', true)->where(fn (Builder $r) => $r
                ->where('key', 'super-admin')
                ->orWhereHas('permissions', fn (Builder $p) => $p->where('key', $permission))))
            ->orWhereHas('directPermissions', fn (Builder $p) => $p->where('key', $permission));
    }
}
