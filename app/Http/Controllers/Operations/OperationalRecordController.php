<?php

namespace App\Http\Controllers\Operations;

use App\Enums\OperationalModule;
use App\Enums\RecordStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Records\OperationalRecordRequest;
use App\Models\Campus;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Auth\ResolvedRoleCentre;
use App\Services\Records\RecordWorkflow;
use App\Services\Reporting\PeriodResolver;
use App\Services\Reporting\ReportBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Shared page-based workflow for the four operational modules: module
 * dashboard + record list, dedicated create / edit / detail pages, and the
 * review / approve / reject actions.
 */
abstract class OperationalRecordController extends Controller
{
    abstract protected function module(): OperationalModule;

    /** @return class-string<OperationalRecordRequest> */
    abstract protected function requestClass(): string;

    /** Extra data for the form view (categories, staff lists, ...). */
    protected function formData(Model $record, ResolvedRoleCentre $resolved): array
    {
        return [];
    }

    /** Persist category breakdowns after the record is saved. */
    protected function persistChildren(Model $record, OperationalRecordRequest $request): void {}

    /** @return array<int, string> */
    protected function showRelations(): array
    {
        return [];
    }

    /** Defaults for a new record. */
    protected function newRecord(Request $request, ResolvedRoleCentre $resolved): Model
    {
        $class = $this->module()->modelClass();
        $campusId = (int) $request->query('campus_id');
        $campus = $resolved->entryCampuses()->firstWhere('id', $campusId) ?? $resolved->primaryCampus ?? $resolved->entryCampuses()->first();

        $record = new $class;
        $record->campus_id = $campus?->id;
        $record->reporting_date = $request->date('date') ?? today();
        $record->responsible_staff_id = $request->user()->id;
        $record->status = RecordStatus::Draft;

        return $record;
    }

    public function index(Request $request, ResolvedRoleCentre $resolved, ReportBuilder $reports, PeriodResolver $periods): View
    {
        $class = $this->module()->modelClass();
        $this->authorize('viewAny', $class);

        $campusIds = $resolved->accessibleCampusIds();
        $filterCampus = $request->integer('campus_id') ?: null;
        if ($filterCampus && $resolved->canAccessCampus($filterCampus)) {
            $campusIds = [$filterCampus];
        }

        $period = $periods->resolve($request->only(['period', 'date', 'week', 'month', 'year', 'quarter', 'half', 'from', 'to']), 'this_month');

        $records = $this->visible($class::query(), $resolved, $request->user())
            ->forCampuses($campusIds)
            ->betweenDates($period->from, $period->to)
            ->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->string('status')))
            ->when($request->filled('q'), fn (Builder $q) => $q->where('reference', 'like', '%'.$request->string('q').'%'))
            ->with(['campus:id,name,code', 'submitter:id,name', 'creator:id,name'])
            ->latest('reporting_date')->latest('id')
            ->paginate(20)->withQueryString();

        $campuses = $campusIds === null ? Campus::active()->get() : Campus::whereIn('id', $campusIds)->get();
        $section = $reports->{$this->module()->value}($period, $campuses->pluck('id')->all(), $campuses);

        return view('operations.index', [
            'module' => $this->module(),
            'records' => $records,
            'section' => $section,
            'period' => $period,
            'campusOptions' => $resolved->hasAllCampusAccess() ? Campus::orderBy('name')->get() : $resolved->campuses,
            'canCreate' => $resolved->can($this->module()->entryPermission()),
        ]);
    }

    public function create(Request $request, ResolvedRoleCentre $resolved): View
    {
        $this->authorize('create', $this->module()->modelClass());

        $record = $this->newRecord($request, $resolved);

        return $this->form($record, $resolved);
    }

    public function store(Request $request, RecordWorkflow $workflow): RedirectResponse
    {
        $this->authorize('create', $this->module()->modelClass());

        /** @var OperationalRecordRequest $form */
        $form = app($this->requestClass());
        $class = $this->module()->modelClass();

        $record = $workflow->save(new $class, $form->recordData(), $request->user(), $form->submitting(),
            fn (Model $r) => $this->persistChildren($r, $form));

        return redirect()->to($record->url())->with('status', $form->submitting()
            ? 'Report '.$record->reference.' submitted successfully.'
            : 'Draft '.$record->reference.' saved. You can continue editing and submit it later.');
    }

    public function show(int $record, ResolvedRoleCentre $resolved): View
    {
        $model = $this->find($record);
        $this->authorize('view', $model);

        $model->load(array_merge([
            'campus', 'creator', 'enteredBy', 'submitter', 'updater', 'reviewer', 'approver', 'rejecter', 'responsibleStaff',
            'activity.user', 'corrections.requester', 'corrections.decider', 'amendments.amender', 'amendments.approver',
        ], $this->showRelations()));

        return view('operations.show', [
            'module' => $this->module(),
            'record' => $model,
            'approvalRequired' => app(RecordWorkflow::class)->approvalRequired($this->module()),
        ]);
    }

    public function edit(int $record, ResolvedRoleCentre $resolved): View|RedirectResponse
    {
        $model = $this->find($record);

        if (! $model->isEditable()) {
            return redirect()->to($model->url())->withErrors(['status' => 'This record is '.strtolower($model->status->label()).($model->isLocked() ? ' and locked' : '').' and can no longer be edited directly. Request a correction instead.']);
        }
        $this->authorize('update', $model);

        return $this->form($model, $resolved);
    }

    public function update(Request $request, int $record, RecordWorkflow $workflow): RedirectResponse
    {
        $model = $this->find($record);
        $this->authorize('update', $model);

        /** @var OperationalRecordRequest $form */
        $form = app($this->requestClass());

        $workflow->save($model, $form->recordData(), $request->user(), $form->submitting(),
            fn (Model $r) => $this->persistChildren($r, $form));

        return redirect()->to($model->url())->with('status', $form->submitting()
            ? 'Report '.$model->reference.' submitted successfully.'
            : 'Changes to '.$model->reference.' saved.');
    }

    public function destroy(int $record, AuditLogger $audit): RedirectResponse
    {
        $model = $this->find($record);
        $this->authorize('delete', $model);

        DB::transaction(function () use ($model, $audit) {
            $audit->log('draft_discarded', $this->module()->value, $model, 'Discarded draft '.$model->reference, app(RecordWorkflow::class)->snapshot($model));
            $model->delete();
        });

        return redirect()->route($this->module()->routePrefix().'.index')->with('status', 'Draft discarded.');
    }

    public function review(Request $request, int $record, RecordWorkflow $workflow): RedirectResponse
    {
        $model = $this->find($record);
        $this->authorize('review', $model);
        $workflow->review($model, $request->user(), $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null);

        return back()->with('status', 'Record marked as reviewed.');
    }

    public function approve(Request $request, int $record, RecordWorkflow $workflow): RedirectResponse
    {
        $model = $this->find($record);
        $this->authorize('approve', $model);
        $workflow->approve($model, $request->user(), $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null);

        return back()->with('status', 'Record approved.');
    }

    public function reject(Request $request, int $record, RecordWorkflow $workflow): RedirectResponse
    {
        $model = $this->find($record);
        $this->authorize('approve', $model);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']], ['reason.required' => 'Give a reason so the campus can correct the record.']);
        $workflow->reject($model, $request->user(), $data['reason']);

        return back()->with('status', 'Record returned to the campus for correction.');
    }

    protected function form(Model $record, ResolvedRoleCentre $resolved): View
    {
        $existing = null;
        if (! $record->exists && $this->module()->isDailyReport() && $record->campus_id) {
            $existing = $record->newQuery()->where('campus_id', $record->campus_id)->whereDate('reporting_date', $record->reporting_date)->first();
        }

        return view('operations.form', array_merge([
            'module' => $this->module(),
            'record' => $record,
            'existing' => $existing,
            'campuses' => $resolved->entryCampuses(),
            'canEnterOnBehalf' => $resolved->can('records.enter-on-behalf'),
            'staffOptions' => $resolved->can('records.enter-on-behalf') ? $this->staffOptions($record, $resolved) : collect(),
        ], $this->formData($record, $resolved)));
    }

    protected function staffOptions(Model $record, ResolvedRoleCentre $resolved)
    {
        return User::query()->active()
            ->when(! $resolved->hasAllCampusAccess(), fn (Builder $q) => $q->whereHas('campuses', fn (Builder $c) => $c->whereIn('campuses.id', $resolved->campuses->pluck('id'))))
            ->orderBy('name')->get(['id', 'name', 'staff_number']);
    }

    protected function find(int $id): Model
    {
        $class = $this->module()->modelClass();

        return $class::query()->findOrFail($id);
    }

    /** Users without campus-wide submission access only see their own records. */
    protected function visible(Builder $query, ResolvedRoleCentre $resolved, User $user): Builder
    {
        if ($resolved->hasAllCampusAccess() || $resolved->can('submissions.view')) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->where('created_by', $user->id)
            ->orWhere('entered_by', $user->id)->orWhere('submitted_by', $user->id)->orWhere('responsible_staff_id', $user->id));
    }

    protected function failIf(bool $condition, string $field, string $message): void
    {
        if ($condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
