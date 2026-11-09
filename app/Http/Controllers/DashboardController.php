<?php

namespace App\Http\Controllers;

use App\Models\Campus;
use App\Services\Auth\ResolvedRoleCentre;
use App\Services\Reporting\DashboardService;
use App\Services\Reporting\PeriodResolver;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Render the user's Role Centre dashboard: the institutional management
     * dashboard for management roles, the campus operational dashboard for
     * everyone else.
     */
    public function __invoke(Request $request, ResolvedRoleCentre $resolved, DashboardService $dashboards, PeriodResolver $periods): View
    {
        $user = $request->user();

        if ($resolved->can('dashboard.management')) {
            $period = $periods->resolve($request->query(), 'this_month');
            $campuses = $resolved->hasAllCampusAccess() ? Campus::active()->get() : $resolved->campuses;
            $selected = collect($request->query('campus_ids', []))->map(fn ($id) => (int) $id)->filter();
            if ($selected->isNotEmpty()) {
                $campuses = $campuses->whereIn('id', $selected->all())->values();
            }

            return view('dashboards.management', [
                'resolved' => $resolved,
                'user' => $user,
                'period' => $period,
                'allCampuses' => $resolved->hasAllCampusAccess() ? Campus::active()->orderBy('name')->get() : $resolved->campuses,
                'selectedCampuses' => $selected->all(),
            ] + $dashboards->management($period, $campuses, $user));
        }

        return view('dashboards.campus', [
            'resolved' => $resolved,
            'user' => $user,
        ] + $dashboards->campus($resolved, $user));
    }
}
