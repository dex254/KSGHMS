<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Campus;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Access management over the existing Staff Database. Staff records come from
 * the KSG staff register (ksg:import-staff); this screen manages their
 * system access, campuses and permissions. Every change is audited.
 */
class StaffController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $staff = User::query()
            ->with(['roles:id,name', 'campuses:id,code,name'])
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', '%'.$request->q.'%')->orWhere('email', 'like', '%'.$request->q.'%')
                ->orWhere('staff_number', 'like', '%'.$request->q.'%')->orWhere('department', 'like', '%'.$request->q.'%')))
            ->when($request->filled('campus_id'), fn ($q) => $q->whereHas('campuses', fn ($c) => $c->where('campuses.id', $request->integer('campus_id'))))
            ->when($request->filled('role_id'), fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('roles.id', $request->integer('role_id'))))
            ->when($request->query('access') === 'none', fn ($q) => $q->whereDoesntHave('roles'))
            ->when($request->query('access') === 'assigned', fn ($q) => $q->whereHas('roles'))
            ->when($request->filled('status'), fn ($q) => $q->where('is_active', $request->query('status') === 'active'))
            ->orderBy('name')
            ->paginate(25)->withQueryString();

        return view('admin.staff.index', [
            'staff' => $staff,
            'campuses' => Campus::orderBy('name')->get(),
            'roles' => Role::orderBy('name')->get(),
        ]);
    }

    public function show(User $staff): View
    {
        $staff->load(['roles.roleCentre', 'campuses', 'directPermissions']);

        return view('admin.staff.show', [
            'staff' => $staff,
            'logins' => AuditLog::where('user_id', $staff->id)->where('module', 'authentication')->latest('created_at')->limit(15)->get(),
            'activity' => AuditLog::where('user_id', $staff->id)->where('module', '!=', 'authentication')->latest('created_at')->latest('id')->limit(25)->get(),
            'changes' => AuditLog::where('auditable_type', $staff->getMorphClass())->where('auditable_id', $staff->id)->latest('created_at')->limit(15)->with('user:id,name')->get(),
        ]);
    }

    public function edit(User $staff): View
    {
        return view('admin.staff.edit', [
            'staff' => $staff->load(['roles', 'campuses', 'directPermissions']),
            'roles' => Role::with('roleCentre')->orderBy('name')->get(),
            'campuses' => Campus::orderBy('name')->get(),
            'permissions' => Permission::orderBy('group')->orderBy('key')->get()->groupBy('group'),
        ]);
    }

    public function update(Request $request, User $staff): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($staff)],
            'phone' => ['nullable', 'string', 'max:30'],
            'department' => ['nullable', 'string', 'max:255'],
            'job_title' => ['nullable', 'string', 'max:255'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['integer', 'exists:roles,id'],
            'campuses' => ['nullable', 'array'],
            'campuses.*' => ['integer', 'exists:campuses,id'],
            'primary_campus' => ['nullable', 'integer'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ]);

        if ($staff->is($request->user()) && $staff->roles()->where('key', 'super-admin')->exists()
            && ! in_array(Role::where('key', 'super-admin')->value('id'), $data['roles'] ?? [])) {
            return back()->withErrors(['roles' => 'You cannot remove your own Super Administrator role.'])->withInput();
        }

        DB::transaction(function () use ($staff, $data) {
            $staff->fill(collect($data)->only(['email', 'phone', 'department', 'job_title'])->all());
            [$old, $new] = $this->audit->diff($staff);
            $staff->save();
            if ($old) {
                $this->audit->log('staff_updated', 'staff', $staff, 'Updated staff details for '.$staff->name, $old, $new);
            }

            $this->syncAudited($staff, 'roles', 'role_changed', 'Role assignments', fn () => $staff->roles()->pluck('key')->sort()->values()->all(),
                fn () => $staff->roles()->sync($data['roles'] ?? []));

            $campusIds = array_map('intval', $data['campuses'] ?? []);
            $primary = in_array((int) ($data['primary_campus'] ?? 0), $campusIds, true) ? (int) $data['primary_campus'] : ($campusIds[0] ?? null);
            $this->syncAudited($staff, 'campuses', 'campus_assignment_changed', 'Campus assignments',
                fn () => $staff->campuses()->get()->map(fn ($c) => $c->code.($c->pivot->is_primary ? '*' : ''))->sort()->values()->all(),
                fn () => $staff->campuses()->sync(collect($campusIds)->mapWithKeys(fn ($id) => [$id => ['is_primary' => $id === $primary]])->all()));

            $this->syncAudited($staff, 'permissions', 'permission_changed', 'Individual permissions', fn () => $staff->directPermissions()->pluck('key')->sort()->values()->all(),
                fn () => $staff->directPermissions()->sync($data['permissions'] ?? []));
        });

        return redirect()->route('admin.staff.show', $staff)->with('status', 'Access for '.$staff->name.' updated.');
    }

    public function toggle(Request $request, User $staff): RedirectResponse
    {
        if ($staff->is($request->user())) {
            return back()->withErrors(['status' => 'You cannot deactivate your own account.']);
        }

        $staff->forceFill(['is_active' => ! $staff->is_active])->save();
        $this->audit->log($staff->is_active ? 'account_activated' : 'account_deactivated', 'staff', $staff,
            ($staff->is_active ? 'Activated' : 'Deactivated').' account of '.$staff->name, ['is_active' => ! $staff->is_active], ['is_active' => $staff->is_active]);

        if (! $staff->is_active) {
            DB::table('sessions')->where('user_id', $staff->id)->delete();
        }

        return back()->with('status', $staff->name.' '.($staff->is_active ? 'activated.' : 'deactivated and signed out of all sessions.'));
    }

    private function syncAudited(User $staff, string $what, string $action, string $label, \Closure $snapshot, \Closure $sync): void
    {
        $before = $snapshot();
        $sync();
        $after = $snapshot();
        if ($before !== $after) {
            $this->audit->log($action, 'staff', $staff, $label.' changed for '.$staff->name, [$what => $before], [$what => $after]);
        }
    }
}
