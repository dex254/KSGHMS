<?php

namespace App\Http\Controllers;

use App\Enums\OperationalModule;
use App\Models\AuditLog;
use App\Models\Campus;
use App\Services\Auth\ResolvedRoleCentre;
use App\Services\Reporting\ComplianceEngine;
use App\Services\Reporting\ReportingPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CampusOverviewController extends Controller
{
    public function overview(ResolvedRoleCentre $resolved, ComplianceEngine $compliance): View
    {
        abort_unless($resolved->hasAllCampusAccess(), 403);

        return $this->listing(Campus::orderByDesc('is_active')->orderBy('name')->get(), $compliance, 'All Campuses');
    }

    public function mine(ResolvedRoleCentre $resolved, ComplianceEngine $compliance): View|RedirectResponse
    {
        if ($resolved->campuses->count() === 1) {
            return redirect()->route('campuses.show', $resolved->campuses->first());
        }

        return $this->listing($resolved->campuses, $compliance, 'My Campuses');
    }

    public function show(Campus $campus, ResolvedRoleCentre $resolved, ComplianceEngine $compliance): View
    {
        abort_unless($resolved->canAccessCampus($campus->id), 403, 'You are not assigned to this campus.');

        $campus->load(['administrator', 'housekeeper', 'reportingRequirements', 'users' => fn ($q) => $q->with('roles:id,name')->orderBy('name')]);
        $week = ReportingPeriod::between(today()->subDays(6), today(), 'custom', 'Last 7 days');

        $recent = collect(OperationalModule::cases())->flatMap(fn (OperationalModule $m) => $m->modelClass()::query()
            ->where('campus_id', $campus->id)->latest('reporting_date')->latest('id')->limit(5)->with('submitter:id,name')->get())
            ->sortByDesc(fn ($r) => $r->reporting_date->timestamp * 1000 + $r->id)->take(10);

        return view('campuses.show', [
            'campus' => $campus,
            'compliance' => $compliance->evaluate($week, collect([$campus])),
            'recent' => $recent,
            'activity' => AuditLog::where('campus_id', $campus->id)->latest('created_at')->latest('id')->limit(15)->get(),
            'canManage' => $resolved->can('campuses.manage'),
            'canReport' => $resolved->canAny(['reports.view', 'reports.consolidated']),
        ]);
    }

    private function listing($campuses, ComplianceEngine $compliance, string $title): View
    {
        $today = ReportingPeriod::between(today(), today(), 'daily', 'Today');
        $week = ReportingPeriod::between(today()->subDays(6), today(), 'custom', 'Last 7 days');

        return view('campuses.overview', [
            'title' => $title,
            'campuses' => $campuses,
            'today' => $compliance->evaluate($today, $campuses),
            'week' => $compliance->evaluate($week, $campuses),
        ]);
    }
}
