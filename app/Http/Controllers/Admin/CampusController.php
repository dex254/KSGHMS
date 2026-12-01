<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OperationalModule;
use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\OperationalCategory;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Campus registration and configuration (Super Administrator). Campuses are
 * deactivated, never deleted, so historical records are preserved.
 */
class CampusController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        return view('admin.campuses.index', [
            'campuses' => Campus::withCount('users')->with(['housekeeper:id,name', 'administrator:id,name'])
                ->when($request->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$request->q.'%')->orWhere('code', 'like', '%'.$request->q.'%')))
                ->orderByDesc('is_active')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.campuses.form', ['campus' => new Campus(['is_active' => true]), 'staff' => $this->staff()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $campus = DB::transaction(function () use ($data, $request) {
            $campus = new Campus($data['campus']);
            $campus->created_by = $request->user()->id;
            $campus->save();
            $campus->ensureReportingRequirements();
            $this->saveRequirements($campus, $data['requirements']);
            $this->audit->log('campus_created', 'campuses', $campus, 'Registered campus '.$campus->name, null, $data['campus']);

            return $campus;
        });

        return redirect()->route('campuses.show', $campus)->with('status', 'Campus '.$campus->name.' registered.');
    }

    public function edit(Campus $campus): View
    {
        $campus->ensureReportingRequirements();

        return view('admin.campuses.form', [
            'campus' => $campus->load(['reportingRequirements', 'hostels.categories', 'users' => fn ($q) => $q->orderBy('name')]),
            'staff' => $this->staff(),
            'roomCategories' => OperationalCategory::for(OperationalModule::Housekeeping)->pluck('name', 'id'),
        ]);
    }

    public function update(Request $request, Campus $campus): RedirectResponse
    {
        $data = $this->validated($request, $campus);

        DB::transaction(function () use ($campus, $data) {
            $campus->fill($data['campus']);
            [$old, $new] = $this->audit->diff($campus);
            $campus->save();
            $changes = $this->saveRequirements($campus, $data['requirements']);
            $hostels = $this->updateHostels($campus, $data['hostels']);
            if ($old || $changes || $hostels) {
                $this->audit->log('campus_updated', 'campuses', $campus, 'Updated campus '.$campus->name, $old, $new,
                    array_filter(['reporting_requirements' => $changes, 'hostels' => $hostels]));
            }
        });

        return redirect()->route('campuses.show', $campus)->with('status', 'Campus details saved.');
    }

    public function toggle(Request $request, Campus $campus): RedirectResponse
    {
        $active = ! $campus->is_active;
        $campus->forceFill(['is_active' => $active, 'deactivated_at' => $active ? null : now()])->save();
        $this->audit->log($active ? 'campus_activated' : 'campus_deactivated', 'campuses', $campus,
            ($active ? 'Activated' : 'Deactivated').' campus '.$campus->name, ['is_active' => ! $active], ['is_active' => $active]);

        return back()->with('status', $campus->name.' '.($active ? 'activated' : 'deactivated. Its historical records are preserved.'));
    }

    public function assignStaff(Request $request, Campus $campus): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'is_primary' => ['boolean'],
        ]);
        $user = User::findOrFail($data['user_id']);

        DB::transaction(function () use ($user, $campus, $request) {
            $before = $user->campuses()->pluck('code')->all();
            if ($request->boolean('is_primary')) {
                DB::table('campus_user')->where('user_id', $user->id)->update(['is_primary' => false]);
            }
            $user->campuses()->syncWithoutDetaching([$campus->id => ['is_primary' => $request->boolean('is_primary') || empty($before)]]);
            $this->audit->log('campus_assignment_changed', 'staff', $user, 'Assigned '.$user->name.' to '.$campus->name,
                ['campuses' => $before], ['campuses' => $user->campuses()->pluck('code')->all()], campusId: $campus->id);
        });

        return back()->with('status', $user->name.' assigned to '.$campus->name.'.');
    }

    public function removeStaff(Campus $campus, User $user): RedirectResponse
    {
        $before = $user->campuses()->pluck('code')->all();
        $user->campuses()->detach($campus->id);
        $this->audit->log('campus_assignment_changed', 'staff', $user, 'Removed '.$user->name.' from '.$campus->name,
            ['campuses' => $before], ['campuses' => $user->campuses()->pluck('code')->all()], campusId: $campus->id);

        return back()->with('status', $user->name.' removed from '.$campus->name.'.');
    }

    private function staff()
    {
        return User::active()->orderBy('name')->get(['id', 'name', 'email', 'staff_number']);
    }

    private function validated(Request $request, ?Campus $campus = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('campuses', 'name')->ignore($campus)],
            'code' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('campuses', 'code')->ignore($campus)],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'administrator_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'housekeeper_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'requirements' => ['nullable', 'array'],
            'requirements.*.is_required' => ['boolean'],
            'requirements.*.frequency' => ['nullable', Rule::in(['daily', 'weekdays'])],
            'hostels' => ['nullable', 'array'],
            'hostels.*' => ['array'],
            'hostels.*.name' => ['required', 'string', 'max:120', 'distinct:ignore_case'],
            'hostels.*.categories' => ['required', 'array', 'min:1'],
            'hostels.*.categories.*' => ['integer', Rule::exists('operational_categories', 'id')->where('module', OperationalModule::Housekeeping->value)],
        ], [
            'hostels.*.name.distinct' => 'Each hostel at this campus needs a different name.',
            'hostels.*.name.required' => 'A hostel name cannot be blank.',
            'hostels.*.categories.required' => 'Choose at least one room category for each hostel.',
        ]);
        $data['code'] = mb_strtoupper($data['code']);

        return [
            'campus' => collect($data)->except(['requirements', 'hostels'])->all(),
            'requirements' => $data['requirements'] ?? [],
            'hostels' => $data['hostels'] ?? [],
        ];
    }

    /**
     * Rename the campus's hostels and set their room categories, which decide
     * the rates their rooms are charged at. Housekeepers name a hostel when
     * they first report on it; administrators correct it here.
     *
     * @param  array<int|string, array{name?: string, categories?: array<int, int|string>}>  $input  hostel id => changes
     * @return array<int, array<string, mixed>> changed hostels
     */
    private function updateHostels(Campus $campus, array $input): array
    {
        $changed = [];
        foreach ($campus->hostels()->with('categories')->get() as $hostel) {
            if (! isset($input[$hostel->id])) {
                continue;
            }
            $name = trim(preg_replace('/\s+/', ' ', (string) ($input[$hostel->id]['name'] ?? $hostel->name)));
            $before = $hostel->categories->pluck('name')->all();
            $categories = array_map('intval', $input[$hostel->id]['categories'] ?? $hostel->categories->pluck('id')->all());
            $sync = $hostel->categories()->sync($categories);

            if ($name !== $hostel->name || array_filter($sync)) {
                $change = ['hostel' => $hostel->name];
                if ($name !== $hostel->name) {
                    $change['renamed_to'] = $name;
                    $hostel->update(['name' => $name]);
                }
                if (array_filter($sync)) {
                    $change['categories'] = ['from' => $before, 'to' => $hostel->categories()->pluck('name')->all()];
                }
                $changed[] = $change;
            }
        }

        return $changed;
    }

    /** @return array<string, mixed> changes */
    private function saveRequirements(Campus $campus, array $input): array
    {
        $changes = [];
        foreach (OperationalModule::cases() as $module) {
            $requirement = $campus->reportingRequirements()->firstWhere('module', $module->value);
            $required = (bool) ($input[$module->value]['is_required'] ?? false);
            $frequency = $input[$module->value]['frequency'] ?? 'daily';
            if ($requirement && ($requirement->is_required !== $required || $requirement->frequency !== $frequency)) {
                $changes[$module->value] = ['from' => [$requirement->is_required, $requirement->frequency], 'to' => [$required, $frequency]];
                $requirement->forceFill([
                    'is_required' => $required,
                    'frequency' => $frequency,
                    'effective_from' => $required && ! $requirement->is_required ? today() : $requirement->effective_from,
                ])->save();
            }
        }

        return $changes;
    }
}
