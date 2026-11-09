<?php

namespace App\Http\Middleware;

use App\Services\Auth\ResolvedRoleCentre;
use App\Services\Auth\RoleCentreResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs on every authenticated route: re-resolves the user's Role Centre so
 * deactivated accounts or revoked roles take effect immediately, and shares
 * the result with controllers and views.
 */
class EnsureAuthorisedStaff
{
    public function __construct(private RoleCentreResolver $resolver) {}

    public function handle(Request $request, Closure $next): Response
    {
        $resolved = $this->resolver->resolve($request->user());

        if (! $resolved) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Your access to the system has changed. Please contact ICT support if you need assistance.',
            ]);
        }

        app()->instance(ResolvedRoleCentre::class, $resolved);
        View::share('roleCentre', $resolved);

        return $next($request);
    }
}
