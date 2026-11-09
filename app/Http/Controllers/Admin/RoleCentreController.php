<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleCentre;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Configure Role Centres (dashboards + modules), roles and their permissions
 * without changing source code.
 */
class RoleCentreController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.role-centres.index', [
            'centres' => RoleCentre::with(['roles' => fn ($q) => $q->withCount('users')->with('permissions:id,key')])->orderBy('priority')->orderBy('name')->get(),
            'modules' => config('ksg.modules'),
        ]);
    }

    public function create(): View
    {
        return view('admin.role-centres.form', ['centre' => new RoleCentre(['priority' => 50, 'is_active' => true, 'modules' => ['dashboard', 'notifications']]), 'modules' => config('ksg.modules')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $centre = new RoleCentre($this->validated($request));
        $centre->key = Str::slug($centre->name);
        $centre->save();
        $this->audit->log('role_centre_created', 'roles', $centre, 'Created Role Centre '.$centre->name, null, $centre->only(['name', 'priority', 'modules']));

        return redirect()->route('admin.role-centres.index')->with('status', 'Role Centre created.');
    }

    public function edit(RoleCentre $roleCentre): View
    {
        return view('admin.role-centres.form', ['centre' => $roleCentre, 'modules' => config('ksg.modules')]);
    }

    public function update(Request $request, RoleCentre $roleCentre): RedirectResponse
    {
        $roleCentre->fill($this->validated($request, $roleCentre));
        [$old, $new] = $this->audit->diff($roleCentre);
        $roleCentre->save();
        if ($old) {
            $this->audit->log('role_centre_updated', 'roles', $roleCentre, 'Updated Role Centre '.$roleCentre->name, $old, $new);
        }

        return redirect()->route('admin.role-centres.index')->with('status', 'Role Centre '.$roleCentre->name.' saved.');
    }

    public function createRole(): View
    {
        return view('admin.role-centres.role', $this->roleForm(new Role(['is_active' => true])));
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $data = $this->validatedRole($request);
        $role = new Role(collect($data)->except('permissions')->all());
        $role->key = Str::slug($data['name']);
        $role->save();
        $role->permissions()->sync($data['permissions'] ?? []);
        $this->audit->log('role_created', 'roles', $role, 'Created role '.$role->name, null, ['permissions' => $role->permissions()->pluck('key')->all()]);

        return redirect()->route('admin.role-centres.index')->with('status', 'Role '.$role->name.' created.');
    }

    public function editRole(Role $role): View
    {
        return view('admin.role-centres.role', $this->roleForm($role->load('permissions')));
    }

    public function updateRole(Request $request, Role $role): RedirectResponse
    {
        $data = $this->validatedRole($request, $role);
        if ($role->key === 'super-admin' && ! ($data['is_active'] ?? false)) {
            return back()->withErrors(['is_active' => 'The Super Administrator role cannot be deactivated.']);
        }

        $role->fill(collect($data)->except('permissions')->all());
        [$old, $new] = $this->audit->diff($role);
        $role->save();

        $before = $role->permissions()->pluck('key')->sort()->values()->all();
        $role->permissions()->sync($data['permissions'] ?? []);
        $after = $role->permissions()->pluck('key')->sort()->values()->all();

        if ($old || $before !== $after) {
            $this->audit->log('permission_changed', 'roles', $role, 'Updated role '.$role->name,
                $old + ($before !== $after ? ['permissions' => $before] : []), $new + ($before !== $after ? ['permissions' => $after] : []));
        }

        return redirect()->route('admin.role-centres.index')->with('status', 'Role '.$role->name.' saved.');
    }

    private function roleForm(Role $role): array
    {
        return [
            'role' => $role,
            'centres' => RoleCentre::orderBy('priority')->get(),
            'permissions' => Permission::orderBy('group')->orderBy('key')->get()->groupBy('group'),
        ];
    }

    private function validated(Request $request, ?RoleCentre $centre = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('role_centres', 'name')->ignore($centre)],
            'description' => ['nullable', 'string', 'max:1000'],
            'priority' => ['required', 'integer', 'between:1,1000'],
            'modules' => ['nullable', 'array'],
            'modules.*' => [Rule::in(array_keys(config('ksg.modules')))],
        ]);

        return $data + ['modules' => [], 'is_active' => $request->boolean('is_active')];
    }

    private function validatedRole(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('roles', 'name')->ignore($role)],
            'description' => ['nullable', 'string', 'max:1000'],
            'role_centre_id' => ['required', 'integer', 'exists:role_centres,id'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ]) + ['is_active' => $request->boolean('is_active')];
    }
}
