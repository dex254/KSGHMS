<?php

namespace App\Console\Commands;

use App\Enums\ComplianceStatus;
use App\Models\Campus;
use App\Services\Notifier;
use App\Services\Reporting\ComplianceEngine;
use App\Services\Reporting\ReportingPeriod;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ksg:missing-submissions')]
#[Description('Notify campuses and management of required submissions missing for the previous day')]
class NotifyMissingSubmissions extends Command
{
    public function handle(ComplianceEngine $compliance, Notifier $notifier): int
    {
        $day = today()->subDay();
        $period = ReportingPeriod::between($day, $day, 'daily', $day->format('j M Y'));
        $campuses = Campus::active()->get();
        $result = $compliance->evaluate($period, $campuses);
        $summary = [];

        foreach ($campuses as $campus) {
            foreach ($result['cells'][$campus->id] ?? [] as $module => $days) {
                $status = $days[$day->toDateString()];
                if (! in_array($status, [ComplianceStatus::Missing, ComplianceStatus::Incomplete], true)) {
                    continue;
                }
                $summary[] = $campus->name.' – '.ucfirst($module);
                $notifier->toPermission($module.'.enter', $campus->id, 'missing_submission',
                    'Missing '.$module.' report – '.$day->format('j M Y'),
                    'The required '.$module.' report for '.$campus->name.' on '.$day->format('j M Y').' was not submitted by the deadline.',
                    route('submissions.index', ['campus_id' => $campus->id, 'date' => $day->toDateString()]));
            }
        }

        if ($summary) {
            $notifier->toPermission('dashboard.management', null, 'missing_submission',
                count($summary).' missing submission(s) for '.$day->format('j M Y'),
                implode('; ', $summary).'.',
                route('reports.compliance', ['period' => 'daily', 'date' => $day->toDateString()]));
        }

        $this->info(count($summary).' missing submission(s).');

        return self::SUCCESS;
    }
}
