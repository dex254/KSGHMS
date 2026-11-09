<?php

namespace App\Console\Commands;

use App\Services\Reporting\ReportScheduleRunner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ksg:run-report-schedules')]
#[Description('Generate and distribute scheduled reports that are due')]
class RunReportSchedules extends Command
{
    public function handle(ReportScheduleRunner $runner): int
    {
        $this->info($runner->runDue().' schedule(s) run.');

        return self::SUCCESS;
    }
}
