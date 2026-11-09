<?php

namespace App\Http\Controllers;

use App\Enums\CorrectionStatus;
use App\Enums\OperationalModule;
use App\Models\CorrectionRequest;
use App\Services\Auth\ResolvedRoleCentre;
use App\Services\Records\CorrectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CorrectionController extends Controller
{
    public function index(Request $request, ResolvedRoleCentre $resolved): View
    {
        $tab = $request->query('tab', $resolved->can('corrections.approve') ? 'pending' : 'mine');

        $corrections = CorrectionRequest::query()
            ->forCampuses($resolved->accessibleCampusIds())
            ->when($tab === 'pending', fn ($q) => $q->pending())
            ->when($tab === 'approved', fn ($q) => $q->where('status', CorrectionStatus::Approved->value))
            ->when($tab === 'decided', fn ($q) => $q->whereIn('status', [CorrectionStatus::Rejected->value, CorrectionStatus::Applied->value]))
            ->when($tab === 'mine' || ! $resolved->canAny(['corrections.approve', 'submissions.view']), fn ($q) => $q->where('requested_by', $request->user()->id))
            ->with(['campus:id,name', 'requester:id,name', 'decider:id,name'])
            ->latest('requested_at')
            ->paginate(20)->withQueryString();

        return view('corrections.index', ['corrections' => $corrections, 'tab' => $tab]);
    }

    public function create(string $module, int $record): View
    {
        $model = $this->record($module, $record);
        $this->authorize('requestCorrection', $model);

        return view('corrections.create', ['record' => $model, 'module' => OperationalModule::from($module)]);
    }

    public function store(Request $request, string $module, int $record, CorrectionService $service): RedirectResponse
    {
        $model = $this->record($module, $record);
        $this->authorize('requestCorrection', $model);

        $data = $request->validate([
            'proposed' => ['required', 'array'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            'explanation' => ['nullable', 'string', 'max:5000'],
        ], ['reason.required' => 'Explain why the correction is needed.', 'reason.min' => 'Please give a fuller reason (at least 10 characters).']);

        $proposed = collect($data['proposed'])->filter(fn ($v) => $v !== null && $v !== '')->all();
        $correction = $service->request($model, $request->user(), $proposed, $data['reason'], $data['explanation'] ?? null);

        return redirect()->route('corrections.show', $correction)->with('status', 'Correction request '.$correction->reference.' sent for approval.');
    }

    public function show(CorrectionRequest $correction): View
    {
        $this->authorize('view', $correction);
        $correction->load(['record', 'campus', 'requester', 'decider', 'amendment.amender']);

        return view('corrections.show', ['correction' => $correction, 'fields' => $correction->record::correctableFields()]);
    }

    public function approve(Request $request, CorrectionRequest $correction, CorrectionService $service): RedirectResponse
    {
        $this->authorize('decide', $correction);
        $data = $request->validate(['decision_notes' => ['nullable', 'string', 'max:2000']]);
        $service->approve($correction, $request->user(), $data['decision_notes'] ?? null);

        return back()->with('status', 'Correction approved. The requester has been notified and can now apply the amendment.');
    }

    public function reject(Request $request, CorrectionRequest $correction, CorrectionService $service): RedirectResponse
    {
        $this->authorize('decide', $correction);
        $data = $request->validate(['decision_notes' => ['required', 'string', 'min:5', 'max:2000']], ['decision_notes.required' => 'Give the reason for rejecting this correction.']);
        $service->reject($correction, $request->user(), $data['decision_notes']);

        return back()->with('status', 'Correction rejected. The original record remains locked.');
    }

    public function amend(CorrectionRequest $correction): View
    {
        $this->authorize('apply', $correction);
        $correction->load('record');

        return view('corrections.amend', ['correction' => $correction, 'fields' => $correction->record::correctableFields()]);
    }

    public function applyAmendment(Request $request, CorrectionRequest $correction, CorrectionService $service): RedirectResponse
    {
        $this->authorize('apply', $correction);
        $data = $request->validate(['proposed' => ['required', 'array']]);
        $service->applyAmendment($correction, $request->user(), $data['proposed']);

        return redirect()->to($correction->record->url())->with('status', 'Amendment applied. The original values are preserved in the amendment history.');
    }

    private function record(string $module, int $id)
    {
        $class = (OperationalModule::tryFrom($module) ?? abort(404))->modelClass();

        return $class::query()->findOrFail($id);
    }
}
