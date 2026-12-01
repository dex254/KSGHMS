<?php

namespace App\Http\Controllers;

use App\Enums\OperationalModule;
use App\Enums\PricingStatus;
use App\Http\Requests\PricingConfigurationRequest;
use App\Models\Campus;
use App\Models\PricingConfiguration;
use App\Models\PricingItem;
use App\Services\AuditLogger;
use App\Services\Auth\ResolvedRoleCentre;
use App\Services\Pricing\ChargeSheet;
use App\Services\Pricing\ChargeSheetBuilder;
use App\Services\Pricing\PriceCatalogue;
use App\Services\Pricing\PricingBreakdown;
use App\Services\Pricing\PricingCalculator;
use App\Services\Pricing\PricingOverview;
use App\Services\Pricing\PricingWorkflow;
use App\Services\Reporting\PeriodResolver;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Pricing Settings: campus price lists for catering, housekeeping,
 * hospitality and conferences, their approval and activation, and the
 * management view of prices and their financial effect.
 */
class PricingController extends Controller
{
    public function __construct(
        private PriceCatalogue $catalogue,
        private PricingWorkflow $workflow,
    ) {}

    public function index(Request $request, ResolvedRoleCentre $resolved, PricingOverview $overview, PeriodResolver $periods, PricingBreakdown $breakdown): View
    {
        $this->authorize('viewAny', PricingConfiguration::class);

        $campuses = $this->campuses($resolved);
        $module = OperationalModule::tryFrom((string) $request->query('module')) ?? OperationalModule::Catering;
        $period = $periods->resolve($request->only(['period', 'date', 'week', 'month', 'year', 'quarter', 'half', 'from', 'to']), 'this_month');

        $awaiting = PricingConfiguration::query()
            ->whereIn('campus_id', $campuses->pluck('id'))
            ->whereIn('status', [PricingStatus::PendingApproval->value, PricingStatus::Approved->value])
            ->with(['campus:id,name,code', 'configurer:id,name'])
            ->orderBy('effective_from')->get();

        $upcoming = PricingConfiguration::query()
            ->whereIn('campus_id', $campuses->pluck('id'))->upcoming()
            ->with(['campus:id,name,code', 'activator:id,name'])
            ->orderBy('effective_from')->get();

        return view('pricing.index', [
            'campuses' => $campuses,
            'module' => $module,
            'matrix' => $overview->matrix($campuses),
            'comparison' => $overview->comparison($module, $campuses),
            'awaiting' => $awaiting,
            'upcoming' => $upcoming,
            'period' => $period,
            'financials' => $overview->financials($period, $campuses->pluck('id')->all()),
            'breakdown' => $breakdown->forPeriod($module, $period, $campuses),
            'catalogue' => $this->catalogue,
            'canManage' => $resolved->can('pricing.manage'),
        ]);
    }

    public function campus(Campus $campus, ResolvedRoleCentre $resolved): View
    {
        $this->authorize('viewAny', PricingConfiguration::class);
        abort_unless($resolved->canAccessCampus($campus->id), 403);

        $configurations = PricingConfiguration::query()->where('campus_id', $campus->id)
            ->with(['items', 'configurer:id,name', 'approver:id,name', 'activator:id,name'])
            ->orderByDesc('effective_from')->orderByDesc('id')->get()
            ->groupBy(fn (PricingConfiguration $c) => $c->module->value);

        return view('pricing.campus', [
            'campus' => $campus,
            'configurations' => $configurations,
            'catalogue' => $this->catalogue,
            'canManage' => $resolved->can('pricing.manage'),
        ]);
    }

    public function history(Request $request, ResolvedRoleCentre $resolved): View
    {
        $this->authorize('viewAny', PricingConfiguration::class);
        $campuses = $this->campuses($resolved);

        $configurations = PricingConfiguration::query()
            ->whereIn('campus_id', $campuses->pluck('id'))
            ->when($request->integer('campus_id'), fn (Builder $q, int $id) => $q->where('campus_id', $id))
            ->when(OperationalModule::tryFrom((string) $request->query('module')), fn (Builder $q, OperationalModule $m) => $q->where('module', $m->value))
            ->when(PricingStatus::tryFrom((string) $request->query('status')), fn (Builder $q, PricingStatus $s) => $q->where('status', $s->value))
            ->with(['campus:id,name,code', 'configurer:id,name', 'approver:id,name'])
            ->latest('effective_from')->latest('id')
            ->paginate(25)->withQueryString();

        return view('pricing.history', ['configurations' => $configurations, 'campuses' => $campuses]);
    }

    /**
     * The consolidated charge sheet of the prices in effect on a date, as a
     * page or (format=pdf) a printable A4 document.
     */
    public function chargeSheet(Request $request, ResolvedRoleCentre $resolved, ChargeSheetBuilder $builder, AuditLogger $audit): View|Response
    {
        $this->authorize('viewAny', PricingConfiguration::class);
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d'], 'format' => ['nullable', 'in:pdf']]);

        $date = isset($data['date']) ? Carbon::parse($data['date'])->startOfDay() : today();
        $sheet = $builder->build($this->campuses($resolved), $date);

        if (($data['format'] ?? null) !== 'pdf') {
            return view('pricing.charge-sheet', ['sheet' => $sheet]);
        }

        $audit->log('charge_sheet_downloaded', 'pricing', null, 'Downloaded the consolidated charge sheet for '.$date->format('j M Y'));

        return Pdf::loadView('pricing.charge-sheet-pdf', ['sheet' => $sheet])->setPaper('a4')
            ->download('ksg-charge-sheet-'.$date->toDateString().'.pdf');
    }

    public function create(Request $request, ResolvedRoleCentre $resolved, ChargeSheet $sheet): View
    {
        $this->authorize('create', PricingConfiguration::class);

        $campuses = $this->campuses($resolved);
        $configuration = new PricingConfiguration([
            'campus_id' => $campuses->firstWhere('id', $request->integer('campus_id'))?->id ?? $campuses->first()?->id,
            'module' => OperationalModule::tryFrom((string) $request->query('module')) ?? OperationalModule::Catering,
            'effective_from' => today(),
        ]);
        $configuration->status = PricingStatus::Draft;

        // Start from the prices in effect so only the changes need entering.
        $current = $configuration->campus_id
            ? PricingConfiguration::query()->forCampusModule($configuration->campus_id, $configuration->module)
                ->active()->with('items')->latest('effective_from')->first()
            : null;

        $prefill = $current?->items->keyBy('pricing_key') ?? collect();
        $campus = $campuses->firstWhere('id', $configuration->campus_id);
        $fromSheet = $request->query('source') === 'charge-sheet' && $sheet->covers($campus);

        if ($fromSheet) {
            // Charge-sheet rates over the prices in effect; prices the sheet does not set are kept.
            foreach ($sheet->prices($campus, $configuration->module)['prices'] as $key => $price) {
                $prefill[$key] = new PricingItem(['pricing_key' => $key, 'unit' => $prefill[$key]->unit ?? null, 'unit_price' => $price['unit_price']]);
            }
            $configuration->notes = $sheet->notes($configuration->module);
        }

        return $this->form($configuration, $campuses, $current, $prefill, $fromSheet);
    }

    public function store(PricingConfigurationRequest $request): RedirectResponse
    {
        $configuration = $this->workflow->save(new PricingConfiguration, $request->configurationData(), $request->prices(), $request->user(), $request->submitting());

        return redirect()->to($configuration->url())->with('status', $request->submitting()
            ? 'Prices '.$configuration->reference.' submitted for approval.'
            : 'Draft prices '.$configuration->reference.' saved.');
    }

    /**
     * The charge-sheet rates of a campus beside the prices in effect, per
     * module, with the actions to bring the campus's prices in line.
     */
    public function rates(Request $request, ResolvedRoleCentre $resolved, ChargeSheet $sheet): View
    {
        $this->authorize('viewAny', PricingConfiguration::class);
        $campuses = $this->campuses($resolved);
        $campus = $campuses->firstWhere('id', $request->integer('campus_id')) ?? $campuses->first();

        $modules = collect(OperationalModule::cases())->map(function (OperationalModule $module) use ($campus, $sheet) {
            $current = $campus ? PricingConfiguration::query()->forCampusModule($campus->id, $module)->effectiveOn(today())
                ->with('items')->latest('effective_from')->first() : null;
            $open = $campus ? PricingConfiguration::query()->forCampusModule($campus->id, $module)
                ->whereIn('status', array_map(fn (PricingStatus $s) => $s->value, [PricingStatus::Draft, PricingStatus::Rejected, PricingStatus::PendingApproval, PricingStatus::Approved]))
                ->latest('id')->first() : null;
            $sheetPrices = $campus && $sheet->covers($campus) ? $sheet->prices($campus, $module)['prices'] : [];
            $currentRates = $current?->rates() ?? [];

            $items = $this->catalogue->items($module)->map(fn (array $item) => $item + [
                'rule' => $this->catalogue->rule($module, $item['key']),
                'sheet' => $sheetPrices[$item['key']]['unit_price'] ?? null,
                'current' => $currentRates[$item['key']] ?? null,
            ]);

            return [
                'module' => $module,
                'current' => $current,
                'open' => $open,
                'items' => $items,
                'differences' => $items->filter(fn ($i) => $i['sheet'] !== null && $i['current'] !== $i['sheet'])->count(),
            ];
        });

        return view('pricing.rates', [
            'campuses' => $campuses,
            'campus' => $campus,
            'onSheet' => $campus && $sheet->covers($campus),
            'modules' => $modules,
            'canManage' => $resolved->can('pricing.manage'),
        ]);
    }

    public function show(PricingConfiguration $pricing, PricingCalculator $calculator, PricingBreakdown $breakdown): View
    {
        $this->authorize('view', $pricing);
        $pricing->load(['campus', 'items', 'configurer', 'submitter', 'approver', 'activator', 'rejecter', 'replacedBy', 'activity.user']);

        $impact = $calculator->impact($pricing);

        return view('pricing.show', [
            'configuration' => $pricing,
            'baselineRates' => $impact['baseline']?->rates() ?? [],
            'impact' => $impact,
            'catalogue' => $this->catalogue,
            'breakdown' => $breakdown->forConfiguration($pricing),
        ]);
    }

    public function edit(PricingConfiguration $pricing, ResolvedRoleCentre $resolved): View
    {
        $this->authorize('update', $pricing);
        $pricing->load('items');

        return $this->form($pricing, $this->campuses($resolved), null, $pricing->items->keyBy('pricing_key'));
    }

    public function update(PricingConfigurationRequest $request, PricingConfiguration $pricing): RedirectResponse
    {
        $this->authorize('update', $pricing);
        $this->workflow->save($pricing, $request->configurationData(), $request->prices(), $request->user(), $request->submitting());

        return redirect()->to($pricing->url())->with('status', $request->submitting()
            ? 'Prices '.$pricing->reference.' submitted for approval.'
            : 'Changes to '.$pricing->reference.' saved.');
    }

    public function submit(Request $request, PricingConfiguration $pricing): RedirectResponse
    {
        $this->authorize('update', $pricing);
        $pricing->load('items');
        $missing = $this->catalogue->items($pricing->module)->where('required', true)->pluck('key')->diff(array_keys($pricing->rates()));
        if ($missing->isNotEmpty()) {
            return redirect()->route('pricing.edit', $pricing)->withErrors(['prices' => 'Enter every required price (0 if not charged) before submitting for approval.']);
        }

        $this->workflow->submit($pricing, $request->user());

        return back()->with('status', 'Prices submitted for approval.');
    }

    public function approve(Request $request, PricingConfiguration $pricing): RedirectResponse
    {
        $this->authorize('approve', $pricing);
        $this->workflow->approve($pricing, $request->user(), $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null);

        return back()->with('status', 'Prices approved. Activate them to put them into effect.');
    }

    public function reject(Request $request, PricingConfiguration $pricing): RedirectResponse
    {
        $this->authorize('reject', $pricing);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']], ['reason.required' => 'Give a reason so the prices can be corrected.']);
        $this->workflow->reject($pricing, $request->user(), $data['reason']);

        return back()->with('status', 'Prices returned for correction.');
    }

    public function activate(Request $request, PricingConfiguration $pricing): RedirectResponse
    {
        $this->authorize('activate', $pricing);
        $this->workflow->activate($pricing, $request->user());

        return back()->with('status', 'Prices activated from '.$pricing->effective_from->format('j M Y').'.');
    }

    public function destroy(PricingConfiguration $pricing): RedirectResponse
    {
        $this->authorize('delete', $pricing);
        $this->workflow->discard($pricing);

        return redirect()->route('pricing.campus', $pricing->campus_id)->with('status', 'Draft prices discarded.');
    }

    /**
     * @param  PricingConfiguration|null  $current  prices in effect, shown for comparison on a new list
     * @param  Collection<string, PricingItem>  $prefill  values the form starts with, by pricing key
     */
    private function form(PricingConfiguration $configuration, Collection $campuses, ?PricingConfiguration $current, Collection $prefill, bool $fromSheet = false): View
    {
        return view('pricing.form', [
            'configuration' => $configuration,
            'campuses' => $campuses,
            'items' => $this->catalogue->items($configuration->module)->map(fn (array $item) => $item + ['rule' => $this->catalogue->rule($configuration->module, $item['key'])]),
            'sourceItems' => $prefill,
            'currentItems' => $current?->items->keyBy('pricing_key') ?? collect(),
            'source' => $current,
            'fromSheet' => $fromSheet,
        ]);
    }

    /** @return Collection<int, Campus> */
    private function campuses(ResolvedRoleCentre $resolved): Collection
    {
        return $resolved->hasAllCampusAccess() ? Campus::active()->orderBy('name')->get() : $resolved->campuses->where('is_active', true)->sortBy('name')->values();
    }
}
