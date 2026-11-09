<?php

namespace App\Console\Commands;

use App\Enums\ComplianceStatus;
use App\Enums\OperationalModule;
use App\Models\Campus;
use App\Models\Setting;
use App\Services\Notifier;
use App\Services\Reporting\ComplianceEngine;
use App\Services\Reporting\ReportingPeriod;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ksg:catering-reminders')]
#[Description('Remind campus staff who have not yet submitted today\'s required catering report')]
class SendCateringReminders extends Command
{
    public function handle(ComplianceEngine $compliance, Notifier $notifier): int
    {
        $today = ReportingPeriod::between(today(), today(), 'daily', 'Today');
        $campuses = Campus::active()->get();
        $result = $compliance->evaluate($today, $campuses, [OperationalModule::Catering]);
        $outstanding = [];

        foreach ($campuses as $campus) {
            $status = $result['cells'][$campus->id]['catering'][today()->toDateString()];
            // Already submitted or not required: no reminder.
            if ($status->isComplete() || $status === ComplianceStatus::NotApplicable) {
                continue;
            }
            $outstanding[] = $campus->name;

            $notifier->toPermission('catering.enter', $campus->id, 'daily_reminder',
                'Reminder: catering report for '.today()->format('j M Y'),
                'The daily catering report for '.$campus->name.' has not been submitted yet. Please submit it before the reporting deadline.',
                route('catering.create', ['campus_id' => $campus->id]), ['type' => 'catering', 'campus' => $campus->id], mail: true);
        }

        if ($outstanding && Setting::get('reminders.escalate_missing', true)) {
            $notifier->toPermission('dashboard.management', null, 'missing_submission',
                'Catering reports outstanding at '.now()->format('H:i'),
                count($outstanding).' campus(es) have not submitted today\'s catering report: '.implode(', ', $outstanding).'.',
                route('reports.compliance', ['period' => 'today']));
        }

        $this->info(count($outstanding).' campus(es) reminded.');

        return self::SUCCESS;
    }
}
