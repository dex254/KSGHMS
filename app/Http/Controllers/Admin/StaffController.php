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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Staff Management over the Staff Database. Most staff records come from the
 * KSG staff register (ksg:import-staff); staff not in the register can be
 * added here. This screen also manages their details, system access, campuses
 * and permissions, and activation. Every change is audited.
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

    public function create(): View
    {
        return view('admin.staff.create', [...$this->formOptions(), 'staff' => new User]);
    }

    /**
     * Registers a staff member who is not (yet) in the KSG staff register
     * import, together with their initial roles, campuses and permissions.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules());

        if ($error = $this->superAdminRoleError($request->user(), new User, $data['roles'] ?? [])) {
            return back()->withErrors(['roles' => $error])->withInput();
        }

        $staff = DB::transaction(function () use ($data) {
            $staff = new User;
            $staff->fill([...collect($data)->only(['staff_number', 'name', 'email', 'phone', 'department', 'job_title'])->all(), 'is_active' => true])->save();
            $this->audit->log('staff_created', 'staff', $staff, 'Added staff member '.$staff->name, null,
                collect($staff->only(['staff_number', 'name', 'email', 'phone', 'department', 'job_title']))->filter()->all());

            $this->syncAccess($staff, $data);

            return $staff;
        });

        return redirect()->route('admin.staff.show', $staff)->with('status', $staff->name.' added to the system.');
    }

    public function edit(User $staff): View
    {
        return view('admin.staff.edit', [...$this->formOptions(), 'staff' => $staff->load(['roles', 'campuses', 'directPermissions'])]);
    }

    public function update(Request $request, User $staff): RedirectResponse
    {
        $data = $request->validate($this->rules($staff));

        if ($error = $this->superAdminRoleError($request->user(), $staff, $data['roles'] ?? [])) {
            return back()->withErrors(['roles' => $error])->withInput();
        }

        DB::transaction(function () use ($staff, $data) {
            $staff->fill(collect($data)->only(['staff_number', 'name', 'email', 'phone', 'department', 'job_title'])->all());
            [$old, $new] = $this->audit->diff($staff);
            $staff->save();
            if ($old) {
                $this->audit->log('staff_updated', 'staff', $staff, 'Updated staff details for '.$staff->name, $old, $new);
            }

            $this->syncAccess($staff, $data);
        });

        return redirect()->route('admin.staff.show', $staff)->with('status', 'Staff record for '.$staff->name.' updated.');
    }

    /** Quick role change from the Staff Management table. */
    public function updateRoles(Request $request, User $staff): RedirectResponse
    {
        $data = $request->validate([
            'roles' => ['nullable', 'array'],
            'roles.*' => ['integer', Rule::exists('roles', 'id')->where('is_active', true)],
        ]);

        // Retired roles are not offered in the table, so keep any the user still holds.
        $roleIds = collect($data['roles'] ?? [])->map(fn ($id) => (int) $id)
            ->merge($staff->roles()->where('roles.is_active', false)->pluck('roles.id'))
            ->unique()->values()->all();

        if ($error = $this->superAdminRoleError($request->user(), $staff, $roleIds)) {
            return back()->withErrors(['status' => $error]);
        }

        $this->syncAudited($staff, 'roles', 'role_changed', 'Role assignments', fn () => $staff->roles()->pluck('key')->sort()->values()->all(),
            fn () => $staff->roles()->sync($roleIds));

        return back()->with('status', 'Roles for '.$staff->name.' updated.');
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

    /** @return array{roles: Collection<int, Role>, campuses: Collection<int, Campus>, permissions: Collection<string, Collection<int, Permission>>} */
    private function formOptions(): array
    {
        return [
            'roles' => Role::with('roleCentre')->orderBy('name')->get(),
            'campuses' => Campus::orderBy('name')->get(),
            'permissions' => Permission::orderBy('group')->orderBy('key')->get()->groupBy('group'),
        ];
    }

    /** @return array<string, array<int, mixed>> */
    private function rules(?User $staff = null): array
    {
        return [
            'staff_number' => ['nullable', 'string', 'max:50', Rule::unique('users', 'staff_number')->ignore($staff)],
            'name' => ['required', 'string', 'max:255'],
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
        ];
    }

    /**
     * The Super Administrator role can only be granted or revoked by a Super
     * Administrator, and nobody can remove it from themselves.
     *
     * @param  array<int, int|string>  $requestedRoleIds
     */
    private function superAdminRoleError(User $actor, User $staff, array $requestedRoleIds): ?string
    {
        $superAdminId = Role::where('key', 'super-admin')->value('id');
        $hadIt = $staff->exists && $staff->roles()->whereKey($superAdminId)->exists();
        $wantsIt = in_array($superAdminId, array_map('intval', $requestedRoleIds), true);

        if ($hadIt === $wantsIt) {
            return null;
        }
        if ($hadIt && $staff->is($actor)) {
            return 'You cannot remove your own Super Administrator role.';
        }
        if (! $actor->roles()->whereKey($superAdminId)->exists()) {
            return 'Only a Super Administrator can grant or remove the Super Administrator role.';
        }

        return null;
    }

    /** @param  array<string, mixed>  $data */
    private function syncAccess(User $staff, array $data): void
    {
        $this->syncAudited($staff, 'roles', 'role_changed', 'Role assignments', fn () => $staff->roles()->pluck('key')->sort()->values()->all(),
            fn () => $staff->roles()->sync($data['roles'] ?? []));

        $campusIds = array_map('intval', $data['campuses'] ?? []);
        $primary = in_array((int) ($data['primary_campus'] ?? 0), $campusIds, true) ? (int) $data['primary_campus'] : ($campusIds[0] ?? null);
        $this->syncAudited($staff, 'campuses', 'campus_assignment_changed', 'Campus assignments',
            fn () => $staff->campuses()->get()->map(fn ($c) => $c->code.($c->pivot->is_primary ? '*' : ''))->sort()->values()->all(),
            fn () => $staff->campuses()->sync(collect($campusIds)->mapWithKeys(fn ($id) => [$id => ['is_primary' => $id === $primary]])->all()));

        $this->syncAudited($staff, 'permissions', 'permission_changed', 'Individual permissions', fn () => $staff->directPermissions()->pluck('key')->sort()->values()->all(),
            fn () => $staff->directPermissions()->sync($data['permissions'] ?? []));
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
