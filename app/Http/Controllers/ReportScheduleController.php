<?php

namespace App\Http\Controllers;

use App\Models\Campus;
use App\Models\GeneratedReport;
use App\Models\ReportDistributionLog;
use App\Models\ReportSchedule;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Auth\ResolvedRoleCentre;
use App\Services\Reporting\ReportBuilder;
use App\Services\Reporting\ReportScheduleRunner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportScheduleController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(): View
    {
        return view('scheduler.index', [
            'schedules' => ReportSchedule::with('creator:id,name')->orderBy('name')->get(),
            'recent' => GeneratedReport::selectRaw('batch, report_schedule_id, MIN(period_from) as period_from, MAX(period_to) as period_to, MAX(created_at) as created_at, COUNT(*) as files, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as failures', ['failed'])
                ->groupBy('batch', 'report_schedule_id')->orderByDesc('created_at')->limit(15)->with('schedule:id,name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('scheduler.form', $this->formData(new ReportSchedule([
            'report_type' => 'comprehensive', 'period' => 'previous_day', 'frequency' => 'daily', 'delivery_time' => '08:00',
            'individual_reports' => true, 'consolidated_report' => true, 'formats' => ['xlsx'], 'is_active' => true,
            'recipients' => ['roles' => ['head-of-housekeeping', 'deputy-director-housekeeping'], 'users' => [], 'emails' => []],
        ])));
    }

    public function store(Request $request, ReportScheduleRunner $runner): RedirectResponse
    {
        $schedule = new ReportSchedule($this->validated($request));
        $schedule->forceFill(['created_by' => $request->user()->id, 'updated_by' => $request->user()->id]);
        $schedule->next_run_at = $runner->nextRun($schedule, now());
        $schedule->save();
        $this->audit->log('schedule_created', 'reports', $schedule, 'Created report schedule "'.$schedule->name.'"', null, $schedule->only(['report_type', 'period', 'frequency', 'delivery_time']));

        return redirect()->route('scheduler.index')->with('status', 'Schedule "'.$schedule->name.'" created. Next run: '.$schedule->next_run_at->format('j M Y H:i').'.');
    }

    public function edit(ReportSchedule $schedule): View
    {
        return view('scheduler.form', $this->formData($schedule));
    }

    public function update(Request $request, ReportSchedule $schedule, ReportScheduleRunner $runner): RedirectResponse
    {
        $schedule->fill($this->validated($request));
        [$old, $new] = $this->audit->diff($schedule);
        $schedule->updated_by = $request->user()->id;
        $schedule->next_run_at = $runner->nextRun($schedule, now());
        $schedule->save();
        $this->audit->log('schedule_updated', 'reports', $schedule, 'Updated report schedule "'.$schedule->name.'"', $old, $new);

        return redirect()->route('scheduler.index')->with('status', 'Schedule updated. Next run: '.$schedule->next_run_at->format('j M Y H:i').'.');
    }

    public function run(Request $request, ReportSchedule $schedule, ReportScheduleRunner $runner): RedirectResponse
    {
        $batch = $runner->run($schedule, $request->user());

        return redirect()->route('scheduler.batch', $batch)->with('status', 'Reports generated and queued for delivery.');
    }

    public function batch(string $batch, ResolvedRoleCentre $resolved): View
    {
        $reports = GeneratedReport::where('batch', $batch)->with('schedule')->orderBy('scope')->get();
        abort_if($reports->isEmpty(), 404);

        $recipient = ReportDistributionLog::where('batch', $batch)->where('recipient_user_id', auth()->id())->exists();
        abort_unless($recipient || $resolved->canAny(['scheduler.view', 'scheduler.manage']), 403);

        return view('scheduler.batch', [
            'batch' => $batch,
            'reports' => $reports,
            'deliveries' => ReportDistributionLog::where('batch', $batch)->with('recipient:id,name')->orderBy('recipient_email')->get(),
            'campusNames' => Campus::pluck('name', 'id'),
        ]);
    }

    public function download(GeneratedReport $report, ResolvedRoleCentre $resolved): StreamedResponse
    {
        $recipient = ReportDistributionLog::where('batch', $report->batch)->where('recipient_user_id', auth()->id())->exists();
        abort_unless($recipient || $resolved->canAny(['scheduler.view', 'scheduler.manage']), 403);
        abort_unless($report->path && Storage::disk('local')->exists($report->path), 404);

        $this->audit->log('report_downloaded', 'reports', $report->schedule, 'Downloaded stored report '.$report->title, context: ['generated_report' => $report->id]);

        return Storage::disk('local')->download($report->path);
    }

    private function formData(ReportSchedule $schedule): array
    {
        return [
            'schedule' => $schedule,
            'types' => ReportBuilder::TYPES,
            'campuses' => Campus::orderBy('name')->get(),
            'roles' => Role::where('is_active', true)->orderBy('name')->get(),
            'staff' => User::active()->orderBy('name')->get(['id', 'name', 'email']),
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'report_type' => ['required', Rule::in(array_keys(ReportBuilder::TYPES))],
            'period' => ['required', Rule::in(array_keys(ReportSchedule::PERIODS))],
            'frequency' => ['required', Rule::in(array_keys(ReportSchedule::FREQUENCIES))],
            'day_of_week' => ['nullable', 'required_if:frequency,weekly', 'integer', 'between:0,6'],
            'day_of_month' => ['nullable', 'integer', 'between:1,28'],
            'delivery_time' => ['required', 'date_format:H:i'],
            'campus_ids' => ['nullable', 'array'],
            'campus_ids.*' => ['integer', 'exists:campuses,id'],
            'individual_reports' => ['boolean'],
            'consolidated_report' => ['boolean'],
            'modules' => ['nullable', 'array'],
            'modules.*' => [Rule::in(['catering', 'housekeeping', 'hospitality', 'conference'])],
            'formats' => ['required', 'array', 'min:1'],
            'formats.*' => [Rule::in(['xlsx', 'pdf', 'csv'])],
            'recipient_roles' => ['nullable', 'array'],
            'recipient_roles.*' => ['string', 'exists:roles,key'],
            'recipient_users' => ['nullable', 'array'],
            'recipient_users.*' => ['integer', 'exists:users,id'],
            'recipient_emails' => ['nullable', 'string', 'max:2000'],
            'template' => ['nullable', 'string', 'max:40'],
            'is_active' => ['boolean'],
        ], ['formats.required' => 'Choose at least one file format.']);

        $emails = collect(preg_split('/[\s,;]+/', (string) ($data['recipient_emails'] ?? ''), -1, PREG_SPLIT_NO_EMPTY))->map(fn ($e) => mb_strtolower($e));
        if ($invalid = $emails->reject(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->first()) {
            throw ValidationException::withMessages(['recipient_emails' => "\"{$invalid}\" is not a valid email address."]);
        }
        if (empty($data['recipient_roles']) && empty($data['recipient_users']) && $emails->isEmpty()) {
            throw ValidationException::withMessages(['recipient_roles' => 'Choose at least one recipient.']);
        }

        return [
            'name' => $data['name'],
            'report_type' => $data['report_type'],
            'period' => $data['period'],
            'frequency' => $data['frequency'],
            'day_of_week' => $data['day_of_week'] ?? null,
            'day_of_month' => $data['day_of_month'] ?? null,
            'delivery_time' => $data['delivery_time'],
            'campus_ids' => array_map('intval', $data['campus_ids'] ?? []) ?: null,
            'individual_reports' => $request->boolean('individual_reports'),
            'consolidated_report' => $request->boolean('consolidated_report'),
            'modules' => $data['modules'] ?? null,
            'formats' => array_values($data['formats']),
            'recipients' => ['roles' => $data['recipient_roles'] ?? [], 'users' => array_map('intval', $data['recipient_users'] ?? []), 'emails' => $emails->values()->all()],
            'template' => $data['template'] ?? 'standard',
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
