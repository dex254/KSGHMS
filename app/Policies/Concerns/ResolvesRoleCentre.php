<?php

namespace App\Policies\Concerns;

use App\Models\User;
use App\Services\Auth\ResolvedRoleCentre;
use App\Services\Auth\RoleCentreResolver;
use Illuminate\Support\Facades\Auth;

trait ResolvesRoleCentre
{
    protected function resolved(User $user): ?ResolvedRoleCentre
    {
        if (Auth::id() === $user->id && app()->bound(ResolvedRoleCentre::class)) {
            return app(ResolvedRoleCentre::class);
        }

        return app(RoleCentreResolver::class)->resolve($user);
    }
}
