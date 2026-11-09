<?php

namespace App\Jobs;

use App\Mail\ScheduledReportMail;
use App\Models\GeneratedReport;
use App\Models\ReportDistributionLog;
use App\Models\Setting;
use App\Services\AuditLogger;
use App\Services\Notifier;
use App\Services\StaffDirectory;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails one recipient the reports of a scheduled run. Failed deliveries are
 * retried; persistent failures are recorded and reported to the Super
 * Administrators.
 */
class DeliverScheduledReport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $logId)
    {
        $this->tries = max(1, (int) Setting::get('reports.max_delivery_attempts', 3));
    }

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(AuditLogger $audit, Notifier $notifier): void
    {
        $log = ReportDistributionLog::with(['schedule', 'recipient'])->findOrFail($this->logId);
        if ($log->status === 'sent') {
            return;
        }

        $reports = GeneratedReport::where('batch', $log->batch)->where('status', 'generated')->get();
        $period = $reports->first() ? $reports->first()->period_from->format('j M Y').($reports->first()->period_from->eq($reports->first()->period_to) ? '' : ' – '.$reports->first()->period_to->format('j M Y')) : '';

        $log->forceFill(['attempts' => $log->attempts + 1])->save();

        try {
            Mail::to($log->recipient_email)->send(new ScheduledReportMail(
                $log->schedule?->name ?? 'Scheduled report', $period, $log->recipient?->name ?? 'Colleague', $reports,
            ));
        } catch (Throwable $e) {
            $log->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 1000)])->save();
            throw $e;
        }

        $log->forceFill(['status' => 'sent', 'sent_at' => now(), 'last_error' => null])->save();
        $audit->log('report_distributed', 'reports', $log->schedule, 'Delivered scheduled report to '.$log->recipient_email, context: ['batch' => $log->batch]);

        if ($log->recipient) {
            $notifier->send($log->recipient, 'report_delivered', ($log->schedule?->name ?? 'Report').' delivered',
                'The '.$period.' report was emailed to '.$log->recipient_email.'.', route('scheduler.batch', $log->batch), ['type' => 'report_batch', 'id' => $log->batch]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $log = ReportDistributionLog::with('schedule')->find($this->logId);
        if (! $log) {
            return;
        }
        $log->forceFill(['status' => 'failed', 'last_error' => mb_substr((string) $exception?->getMessage(), 0, 1000)])->save();

        app(AuditLogger::class)->log('report_delivery_failed', 'reports', $log->schedule, 'Report delivery to '.$log->recipient_email.' failed after '.$log->attempts.' attempt(s)',
            context: ['batch' => $log->batch, 'error' => $log->last_error]);

        app(Notifier::class)->send(app(StaffDirectory::class)->withRoles(['super-admin']), 'report_failed',
            'Report delivery failed – '.($log->schedule?->name ?? 'scheduled report'),
            'Delivery to '.$log->recipient_email.' failed after '.$log->attempts.' attempt(s): '.$log->last_error,
            route('scheduler.batch', $log->batch), ['type' => 'report_batch', 'id' => $log->batch], mail: true);
    }
}
