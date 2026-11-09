<?php

namespace App\Http\Middleware;

use App\Services\Auth\ResolvedRoleCentre;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route guard: `permission:reports.view|reports.consolidated` passes when the
 * user holds any of the listed permissions.
 */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string $permissions): Response
    {
        $resolved = app()->bound(ResolvedRoleCentre::class) ? app(ResolvedRoleCentre::class) : null;

        abort_unless($resolved?->canAny(explode('|', $permissions)), 403, 'You do not have access to this module.');

        return $next($request);
    }
}
