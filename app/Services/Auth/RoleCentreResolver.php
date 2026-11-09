<?php

namespace App\Services\Auth;

use App\Models\User;

class RoleCentreResolver
{
    /**
     * Resolve the Role Centre for a staff member. When a user holds several
     * roles, the Role Centre with the lowest priority number provides the
     * dashboard; permissions are the union of every active role plus any
     * individual grants, and navigation is the union of the Role Centres'
     * modules (each still gated by permission). Returns null if the user is
     * not authorised for any Role Centre.
     */
    public function resolve(User $user): ?ResolvedRoleCentre
    {
        if (! $user->is_active) {
            return null;
        }

        $roles = $user->activeRoles();

        if ($roles->isEmpty()) {
            return null;
        }

        $centres = $roles->pluck('roleCentre')->unique('id');

        $roleCentre = $centres->sortBy([['priority', 'asc'], ['id', 'asc']])->first();

        $permissions = $roles
            ->flatMap(fn ($role) => $role->permissions->pluck('key'))
            ->merge($user->directPermissions()->pluck('key'))
            ->unique()
            ->values();

        $moduleKeys = $centres
            ->flatMap(fn ($centre) => collect($centre->modules ?? [])->map(fn ($m) => is_array($m) ? ($m['key'] ?? null) : $m))
            ->filter()
            ->unique()
            ->values();

        $campuses = $user->campuses()->where('campuses.is_active', true)->orderBy('name')->get();

        $primary = $campuses->firstWhere('pivot.is_primary', true) ?? $campuses->first();

        return new ResolvedRoleCentre($roleCentre, $roles, $permissions, $campuses, $primary, $moduleKeys);
    }
}
