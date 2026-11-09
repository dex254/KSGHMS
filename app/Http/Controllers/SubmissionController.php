<?php

namespace App\Http\Controllers;

use App\Enums\OperationalModule;
use App\Enums\RecordStatus;
use App\Models\Campus;
use App\Models\User;
use App\Services\Auth\ResolvedRoleCentre;
use App\Services\Records\RecordWorkflow;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Daily Submissions: one table across all four operational modules.
 */
class SubmissionController extends Controller
{
    public function index(Request $request, ResolvedRoleCentre $resolved): View
    {
        return $this->listing($request, $resolved, 'Daily Submissions', 'All operational records submitted by the campuses you can access.');
    }

    public function drafts(Request $request, ResolvedRoleCentre $resolved): View
    {
        $request->merge(['status' => 'draft', 'mine' => 1]);

        return $this->listing($request, $resolved, 'My Drafts', 'Records you started but have not yet submitted.', 'drafts');
    }

    public function history(Request $request, ResolvedRoleCentre $resolved): View
    {
        $request->merge(['mine' => 1]);

        return $this->listing($request, $resolved, 'Submission History', 'Every record you created, entered, submitted or were responsible for.', 'history');
    }

    private function listing(Request $request, ResolvedRoleCentre $resolved, string $title, string $intro, string $mode = 'all'): View
    {
        $filters = $request->validate([
            'module' => ['nullable', 'in:'.implode(',', array_keys(OperationalModule::options()))],
            'status' => ['nullable', 'in:'.implode(',', array_keys(RecordStatus::options()))],
            'campus_id' => ['nullable', 'integer'],
            'staff_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'q' => ['nullable', 'string', 'max:60'],
        ]);

        $user = $request->user();
        $ownOnly = $mode !== 'all' || ! ($resolved->hasAllCampusAccess() || $resolved->can('submissions.view'));
        $campusIds = $resolved->accessibleCampusIds();
        if (! empty($filters['campus_id']) && $resolved->canAccessCampus((int) $filters['campus_id'])) {
            $campusIds = [(int) $filters['campus_id']];
        }

        $modules = collect(OperationalModule::cases())
            ->filter(fn ($m) => empty($filters['module']) || $filters['module'] === $m->value)
            ->filter(fn ($m) => $resolved->canAny([$m->entryPermission(), 'campuses.view-all', 'submissions.view']));

        $query = null;
        foreach ($modules as $module) {
            $part = DB::table($module->table())
                ->selectRaw('? as module, id, reference, campus_id, reporting_date, status, is_late, locked_at, responsible_staff_id, created_by, submitted_by, submitted_at, approved_by, rejected_by, updated_at', [$module->value])
                ->when($campusIds !== null, fn (Builder $q) => $q->whereIn('campus_id', $campusIds))
                ->when($ownOnly, fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('created_by', $user->id)
                    ->orWhere('entered_by', $user->id)->orWhere('submitted_by', $user->id)->orWhere('responsible_staff_id', $user->id)))
                ->when($mode === 'history', fn (Builder $q) => $q->where('status', '!=', RecordStatus::Draft->value))
                ->when(! empty($filters['status']), fn (Builder $q) => $q->where('status', $filters['status']))
                ->when(! empty($filters['date']), fn (Builder $q) => $q->whereDate('reporting_date', $filters['date']))
                ->when(! empty($filters['from']), fn (Builder $q) => $q->whereDate('reporting_date', '>=', $filters['from']))
                ->when(! empty($filters['to']), fn (Builder $q) => $q->whereDate('reporting_date', '<=', $filters['to']))
                ->when(! empty($filters['q']), fn (Builder $q) => $q->where('reference', 'like', '%'.$filters['q'].'%'))
                ->when(! empty($filters['staff_id']), fn (Builder $q) => $q->where(fn (Builder $q) => $q
                    ->where('created_by', $filters['staff_id'])->orWhere('submitted_by', $filters['staff_id'])->orWhere('responsible_staff_id', $filters['staff_id'])));
            $query = $query ? $query->unionAll($part) : $part;
        }

        $rows = $query
            ? DB::query()->fromSub($query, 'records')->orderByDesc('reporting_date')->orderByDesc('updated_at')->paginate(25)->withQueryString()
            : null;

        $userIds = $rows ? collect($rows->items())->flatMap(fn ($r) => [$r->responsible_staff_id, $r->created_by, $r->submitted_by, $r->approved_by])->filter()->unique() : collect();

        return view('submissions.index', [
            'title' => $title,
            'intro' => $intro,
            'mode' => $mode,
            'rows' => $rows,
            'users' => User::whereIn('id', $userIds)->get(['id', 'name'])->keyBy('id'),
            'campusNames' => Campus::pluck('name', 'id'),
            'campusOptions' => $resolved->hasAllCampusAccess() ? Campus::orderBy('name')->get() : $resolved->campuses,
            'staffOptions' => $ownOnly ? collect() : User::active()->orderBy('name')
                ->when($campusIds !== null, fn ($q) => $q->whereHas('campuses', fn ($c) => $c->whereIn('campuses.id', $campusIds)))->get(['id', 'name']),
            'approvalRequired' => collect(OperationalModule::cases())->mapWithKeys(fn ($m) => [$m->value => app(RecordWorkflow::class)->approvalRequired($m)]),
            'filters' => $filters,
        ]);
    }
}
