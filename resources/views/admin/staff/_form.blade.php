{{-- Staff details and access form, shared by the add and edit screens. --}}
@php
    $selectedRoles = array_map('intval', old('roles', $staff->roles->pluck('id')->all()));
    $selectedCampuses = array_map('intval', old('campuses', $staff->campuses->pluck('id')->all()));
    $primary = (int) old('primary_campus', $staff->campuses->firstWhere('pivot.is_primary', true)?->id);
    $selectedPermissions = array_map('intval', old('permissions', $staff->directPermissions->pluck('id')->all()));
@endphp
<form method="POST" action="{{ $staff->exists ? route('admin.staff.update', $staff) : route('admin.staff.store') }}" class="space-y-5">
    @csrf
    @if ($staff->exists) @method('PUT') @endif
    <x-form-section title="Staff details">
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <x-field name="name" label="Full name" required :value="$staff->name" />
            <x-field name="staff_number" label="Staff number" :value="$staff->staff_number" />
            <x-field type="email" name="email" label="Institutional email" required :value="$staff->email" help="Used for sign-in codes." />
            <x-field name="phone" label="Telephone" :value="$staff->phone" />
            <x-field name="department" label="Department" :value="$staff->department" />
            <x-field name="job_title" label="Designation" :value="$staff->job_title" />
        </div>
    </x-form-section>
    <x-form-section title="Roles and Role Centre" description="Without an active role the staff member cannot sign in. The Role Centre with the highest priority becomes the user's dashboard; permissions from all roles are combined.">
        @error('roles')<p class="mb-3 text-sm text-red-700">{{ $message }}</p>@enderror
        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($roles->where('is_active', true) as $role)
                <label class="flex items-start gap-3 rounded-xl border border-neutral-200 p-3 has-[:checked]:border-ksg-green has-[:checked]:bg-ksg-green-50">
                    <input type="checkbox" name="roles[]" value="{{ $role->id }}" @checked(in_array($role->id, $selectedRoles, true)) class="mt-0.5 rounded border-neutral-300 text-ksg-green">
                    <span><span class="block text-sm font-medium">{{ $role->name }}</span><span class="block text-xs text-neutral-500">Role Centre: {{ $role->roleCentre?->name ?? '—' }}</span></span>
                </label>
            @endforeach
        </div>
    </x-form-section>
    <x-form-section title="Campus assignments">
        <div class="ksg-table-wrap">
            <table class="ksg-table">
                <thead><tr><th>Campus</th><th>Assigned</th><th>Primary</th></tr></thead>
                <tbody>
                @foreach ($campuses as $c)
                    <tr>
                        <td>{{ $c->name }} @unless ($c->is_active)<span class="text-xs text-neutral-500">(inactive)</span>@endunless</td>
                        <td><input type="checkbox" name="campuses[]" value="{{ $c->id }}" @checked(in_array($c->id, $selectedCampuses, true)) class="h-5 w-5 rounded border-neutral-300 text-ksg-green" aria-label="Assign {{ $c->name }}"></td>
                        <td><input type="radio" name="primary_campus" value="{{ $c->id }}" @checked($primary === $c->id) class="h-5 w-5 border-neutral-300 text-ksg-green" aria-label="{{ $c->name }} primary"></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </x-form-section>
    <x-form-section title="Individual permissions" description="Granted in addition to the roles above — for example, the operational modules a Support Staff member may enter." collapsible :open="count($selectedPermissions) > 0">
        <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($permissions as $group => $items)
                <fieldset>
                    <legend class="text-sm font-semibold text-ksg-brown">{{ $group ?: 'Other' }}</legend>
                    <div class="mt-2 space-y-1.5">
                        @foreach ($items as $p)
                            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="permissions[]" value="{{ $p->id }}" @checked(in_array($p->id, $selectedPermissions, true)) class="mt-0.5 rounded border-neutral-300 text-ksg-green"><span>{{ $p->name }} <span class="block font-mono text-[11px] text-neutral-400">{{ $p->key }}</span></span></label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
        </div>
    </x-form-section>
    <div class="flex gap-2">
        <button class="ksg-btn-primary">{{ $staff->exists ? 'Save changes' : 'Add staff member' }}</button>
        <a href="{{ $staff->exists ? route('admin.staff.show', $staff) : route('admin.staff.index') }}" class="ksg-btn-secondary">Cancel</a>
    </div>
</form>
