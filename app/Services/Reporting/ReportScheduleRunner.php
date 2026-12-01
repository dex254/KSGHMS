<?php

namespace App\Services\Reporting;

use App\Jobs\DeliverScheduledReport;
use App\Models\Campus;
use App\Models\GeneratedReport;
use App\Models\ReportDistributionLog;
use App\Models\ReportSchedule;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Notifier;
use App\Services\StaffDirectory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Generates and distributes scheduled reports. Runs from the scheduler, so
 * no user needs to be signed in.
 */
class ReportScheduleRunner
{
    public function __construct(
        private ReportBuilder $builder,
        private ReportExporter $exporter,
        private PeriodResolver $periods,
        private StaffDirectory $directory,
        private AuditLogger $audit,
        private Notifier $notifier,
    ) {}

    /** @return int number of schedules run */
    public function runDue(?Carbon $now = null): int
    {
        $now ??= now();
        $count = 0;

        ReportSchedule::query()->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('next_run_at')->orWhere('next_run_at', '<=', $now))
            ->get()
            ->each(function (ReportSchedule $schedule) use ($now, &$count) {
                if ($schedule->next_run_at === null) {
                    $schedule->forceFill(['next_run_at' => $this->nextRun($schedule, $now)])->save();

                    return;
                }
                $this->run($schedule, null, $now);
                $count++;
            });

        return $count;
    }

    /** Generate all reports for one schedule run and queue their delivery. */
    public function run(ReportSchedule $schedule, ?User $triggeredBy = null, ?Carbon $now = null): string
    {
        $now ??= now();
        $batch = (string) Str::uuid();
        $period = $this->periods->relative($schedule->period, $now);
        $campuses = $schedule->campus_ids
            ? Campus::whereIn('id', $schedule->campus_ids)->get()
            : Campus::active()->get();

        $moduleType = in_array($schedule->report_type, ['catering', 'housekeeping', 'hospitality', 'conference'], true) ? $schedule->report_type : null;

        $jobs = [];
        if ($schedule->individual_reports) {
            foreach ($campuses as $campus) {
                $jobs[] = ['campus', $moduleType ?? 'campus', collect([$campus])];
            }
        }
        if ($schedule->consolidated_report && $campuses->count() > 0) {
            $type = $moduleType ?? ($schedule->report_type === 'campus' ? 'consolidated' : $schedule->report_type);
            $jobs[] = ['consolidated', $type, $campuses];
        }

        foreach ($jobs as [$scope, $type, $set]) {
            foreach ($schedule->formats as $format) {
                $this->generate($schedule, $batch, $scope, $type, $period, $set, $format, $triggeredBy);
            }
        }

        $schedule->forceFill(['last_run_at' => $now, 'next_run_at' => $this->nextRun($schedule, $now)])->save();

        $this->audit->log('report_generated', 'reports', $schedule, 'Ran schedule "'.$schedule->name.'" for '.$period->label,
            context: ['batch' => $batch, 'triggered_by' => $triggeredBy?->name ?? 'scheduler'], user: $triggeredBy);

        $this->distribute($schedule, $batch);

        if ($schedule->creator && ! $schedule->creator->is($triggeredBy)) {
            $this->notifier->send($schedule->creator, 'report_generated', $schedule->name.' generated',
                'Reports for '.$period->label.' were generated.', route('scheduler.batch', $batch), ['type' => 'report_batch', 'id' => $batch]);
        }

        return $batch;
    }

    /** Next delivery time strictly after $after. */
    public function nextRun(ReportSchedule $schedule, Carbon $after): Carbon
    {
        [$hour, $minute] = array_map('intval', explode(':', $schedule->delivery_time) + [1 => 0]);
        $candidate = $after->copy()->setTime($hour, $minute);
        $day = max(1, min(28, (int) ($schedule->day_of_month ?: 1)));

        $advance = match ($schedule->frequency) {
            'weekly' => function (Carbon $c) use ($schedule, $hour, $minute) {
                $c = $c->copy()->next((int) ($schedule->day_of_week ?? 1))->setTime($hour, $minute);

                return $c;
            },
            'monthly' => fn (Carbon $c) => $c->copy()->startOfMonth()->addMonthNoOverflow()->setDay($day)->setTime($hour, $minute),
            'quarterly' => fn (Carbon $c) => $this->nextMonthIn($c, [1, 4, 7, 10], $day, $hour, $minute),
            'half_yearly' => fn (Carbon $c) => $this->nextMonthIn($c, [1, 7], $day, $hour, $minute),
            'annually' => fn (Carbon $c) => $this->nextMonthIn($c, [1], $day, $hour, $minute),
            default => fn (Carbon $c) => $c->copy()->addDay()->setTime($hour, $minute),
        };

        // First candidate on/after today that matches the frequency.
        $matches = match ($schedule->frequency) {
            'weekly' => fn (Carbon $c) => $c->dayOfWeek === (int) ($schedule->day_of_week ?? 1),
            'monthly' => fn (Carbon $c) => $c->day === $day,
            'quarterly' => fn (Carbon $c) => $c->day === $day && in_array($c->month, [1, 4, 7, 10], true),
            'half_yearly' => fn (Carbon $c) => $c->day === $day && in_array($c->month, [1, 7], true),
            'annually' => fn (Carbon $c) => $c->day === $day && $c->month === 1,
            default => fn (Carbon $c) => true,
        };

        if ($matches($candidate) && $candidate->gt($after)) {
            return $candidate;
        }

        return $advance($candidate);
    }

    private function nextMonthIn(Carbon $from, array $months, int $day, int $hour, int $minute): Carbon
    {
        $c = $from->copy()->startOfMonth()->addMonthNoOverflow();
        while (! in_array($c->month, $months, true)) {
            $c->addMonthNoOverflow();
        }

        return $c->setDay($day)->setTime($hour, $minute);
    }

    private function generate(ReportSchedule $schedule, string $batch, string $scope, string $type, ReportingPeriod $period, Collection $campuses, string $format, ?User $by): void
    {
        $record = new GeneratedReport;
        try {
            $report = $this->builder->build($type, $period, $campuses, $by, $schedule->modules ?: null, compareWith: $this->periods->shift($period, -1));
            $contents = match ($format) {
                'pdf' => $this->exporter->pdf($report),
                'csv' => $this->exporter->csv($report),
                default => $this->exporter->excel($report),
            };
            $path = 'reports/'.now()->format('Y/m').'/'.$batch.'/'.$this->exporter->filename($report, $format === 'xlsx' ? 'xlsx' : $format);
            Storage::disk('local')->put($path, $contents);

            $record->forceFill(['title' => $report['title'], 'path' => $path, 'status' => 'generated']);
        } catch (Throwable $e) {
            Log::error('Scheduled report generation failed', ['schedule' => $schedule->id, 'exception' => $e->getMessage()]);
            $record->forceFill(['title' => ReportBuilder::TYPES[$type] ?? $type, 'status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);
        }

        $record->forceFill([
            'batch' => $batch,
            'report_schedule_id' => $schedule->id,
            'report_type' => $type,
            'period_from' => $period->from,
            'period_to' => $period->to,
            'campus_ids' => $campuses->pluck('id')->all(),
            'scope' => $scope,
            'format' => $format,
            'generated_by' => $by?->id,
        ])->save();
    }

    private function distribute(ReportSchedule $schedule, string $batch): void
    {
        $recipients = $schedule->recipients ?? [];
        $users = $this->directory->withRoles($recipients['roles'] ?? [])
            ->merge(User::active()->whereIn('id', $recipients['users'] ?? [])->get())
            ->unique('id');

        $emails = $users->mapWithKeys(fn (User $u) => [$u->email => $u->id]);
        foreach ($recipients['emails'] ?? [] as $email) {
            $emails[mb_strtolower(trim($email))] ??= null;
        }

        foreach ($emails as $email => $userId) {
            $log = new ReportDistributionLog;
            $log->forceFill([
                'batch' => $batch,
                'report_schedule_id' => $schedule->id,
                'recipient_user_id' => $userId,
                'recipient_email' => $email,
                'status' => 'pending',
            ])->save();

            DeliverScheduledReport::dispatch($log->id);
        }
    }
}
