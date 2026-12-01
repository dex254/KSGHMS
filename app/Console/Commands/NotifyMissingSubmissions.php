<?php

namespace App\Console\Commands;

use App\Enums\ComplianceStatus;
use App\Enums\OperationalModule;
use App\Models\Campus;
use App\Models\User;
use App\Services\Notifier;
use App\Services\Reporting\ComplianceEngine;
use App\Services\Reporting\ReportingPeriod;
use App\Services\StaffDirectory;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('ksg:missing-submissions')]
#[Description('Email campus staff and notify management of required submissions missing for the previous day')]
class NotifyMissingSubmissions extends Command
{
    public function handle(ComplianceEngine $compliance, Notifier $notifier, StaffDirectory $directory): int
    {
        $day = today()->subDay();
        $period = ReportingPeriod::between($day, $day, 'daily', $day->format('j M Y'));
        $campuses = Campus::active()->get();
        $result = $compliance->evaluate($period, $campuses);
        $summary = [];

        foreach ($campuses as $campus) {
            $missingModules = [];
            foreach ($result['cells'][$campus->id] ?? [] as $module => $days) {
                if (in_array($days[$day->toDateString()], [ComplianceStatus::Missing, ComplianceStatus::Incomplete], true)) {
                    $missingModules[] = OperationalModule::from($module);
                }
            }

            if ($missingModules === []) {
                continue;
            }

            foreach ($missingModules as $module) {
                $summary[] = $campus->name.' – '.$module->label();
            }

            $this->emailCampusStaff($campus, $day, $missingModules, $notifier, $directory);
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

    /**
     * One email per staff member listing every missing report they can enter,
     * each with a link that opens the form for that campus and day. Submitting
     * it sends the late record to the campus reviewers.
     *
     * @param  list<OperationalModule>  $missingModules
     */
    private function emailCampusStaff(Campus $campus, Carbon $day, array $missingModules, Notifier $notifier, StaffDirectory $directory): void
    {
        /** @var array<int, array{user: User, modules: list<OperationalModule>}> $recipients */
        $recipients = [];
        foreach ($missingModules as $module) {
            foreach ($directory->withPermission($module->entryPermission(), $campus->id) as $user) {
                $recipients[$user->id] ??= ['user' => $user, 'modules' => []];
                $recipients[$user->id]['modules'][] = $module;
            }
        }

        $date = $day->format('j M Y');
        $submissionsUrl = route('submissions.index', ['campus_id' => $campus->id, 'date' => $day->toDateString()]);

        foreach ($recipients as ['user' => $user, 'modules' => $modules]) {
            $labels = array_map(fn (OperationalModule $m) => strtolower($m->label()), $modules);
            $links = [];
            foreach ($modules as $module) {
                $links['Submit the '.strtolower($module->label()).' report for '.$date.' for review'] =
                    route($module->routePrefix().'.create', ['campus_id' => $campus->id, 'date' => $day->toDateString()]);
            }
            $links['View '.$campus->name.' submissions for '.$date] = $submissionsUrl;

            $notifier->send($user, 'missing_submission',
                'No '.implode(', ', $labels).' report received – '.$campus->name.', '.$date,
                'No action was taken on the required '.implode(', ', $labels).' report(s) for '.$campus->name.' on '.$date.': nothing was submitted by the deadline. '
                    .'Please submit the missing report(s) using the links below. Late submissions are marked as late and sent to the campus reviewers.',
                count($modules) === 1 ? reset($links) : $submissionsUrl,
                ['type' => 'campus', 'id' => $campus->id],
                mail: true,
                links: $links,
            );
        }
    }
}
