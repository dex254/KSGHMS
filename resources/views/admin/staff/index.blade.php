@extends('layouts.app')
@section('title', 'Staff Management')
@section('breadcrumbs')<x-crumb>Staff Management</x-crumb>@endsection
@section('content')
    <x-page-header title="Staff Management" subtitle="Staff records come from the KSG staff register, and staff not in the register can be added here. Manage their details, roles, campuses, permissions and account status.">
        <x-slot:actions><a href="{{ route('admin.staff.create') }}" class="ksg-btn-primary">Add staff member</a></x-slot:actions>
    </x-page-header>
    <form method="GET" class="ksg-card mb-6 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-7">
        <div class="lg:col-span-2"><label class="ksg-label text-xs" for="q">Search</label><input id="q" name="q" value="{{ request('q') }}" placeholder="Name, email, staff no. or department" class="ksg-input mt-1 py-2"></div>
        <div><label class="ksg-label text-xs" for="campus">Campus</label><select id="campus" name="campus_id" class="ksg-input mt-1 py-2"><option value="">All</option>@foreach ($campuses as $c)<option value="{{ $c->id }}" @selected((int) request('campus_id') === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        <div><label class="ksg-label text-xs" for="role">Role</label><select id="role" name="role_id" class="ksg-input mt-1 py-2"><option value="">All</option>@foreach ($roles as $r)<option value="{{ $r->id }}" @selected((int) request('role_id') === $r->id)>{{ $r->name }}{{ $r->is_active ? '' : ' (retired)' }}</option>@endforeach</select></div>
        <div><label class="ksg-label text-xs" for="access">System access</label><select id="access" name="access" class="ksg-input mt-1 py-2"><option value="">All</option><option value="assigned" @selected(request('access') === 'assigned')>Has a role</option><option value="none" @selected(request('access') === 'none')>No role</option></select></div>
        <div><label class="ksg-label text-xs" for="status">Status</label><select id="status" name="status" class="ksg-input mt-1 py-2"><option value="">All</option><option value="active" @selected(request('status') === 'active')>Active</option><option value="inactive" @selected(request('status') === 'inactive')>Inactive</option></select></div>
        <div class="flex items-end gap-2"><button class="ksg-btn-primary">Search</button><a href="{{ route('admin.staff.index') }}" class="ksg-btn-secondary">Reset</a></div>
    </form>
    <section class="ksg-card">
        <div class="ksg-table-wrap">
            <table class="ksg-table">
                <thead><tr><th>Name</th><th>Staff no.</th><th>Email</th><th>Department</th><th>Roles</th><th>Campuses</th><th>Status</th><th>Last login</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                @forelse ($staff as $s)
                    <tr>
                        <td class="whitespace-nowrap"><a class="ksg-link" href="{{ route('admin.staff.show', $s) }}">{{ $s->name }}</a></td>
                        <td class="font-mono text-xs">{{ $s->staff_number ?? '—' }}</td>
                        <td>{{ $s->email }}</td>
                        <td>{{ $s->department ?? '—' }}</td>
                        <td class="min-w-48">
                            <details class="group">
                                <summary class="flex cursor-pointer list-none items-center gap-1 [&::-webkit-details-marker]:hidden" title="Change roles">
                                    <span>{{ $s->roles->pluck('name')->join(', ') ?: '—' }}</span>
                                    <svg class="h-4 w-4 shrink-0 text-neutral-400 transition group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                                    <span class="sr-only">Change roles for {{ $s->name }}</span>
                                </summary>
                                <form method="POST" action="{{ route('admin.staff.roles.update', $s) }}" class="mt-2 space-y-1.5 rounded-xl border border-neutral-200 bg-white p-3">
                                    @csrf @method('PATCH')
                                    @foreach ($roles->where('is_active', true) as $role)
                                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="roles[]" value="{{ $role->id }}" @checked($s->roles->contains($role)) class="rounded border-neutral-300 text-ksg-green">{{ $role->name }}</label>
                                    @endforeach
                                    <button class="ksg-btn-primary mt-2 px-3 py-1.5 text-xs">Save roles</button>
                                </form>
                            </details>
                        </td>
                        <td>{{ $s->campuses->pluck('code')->join(', ') ?: '—' }}</td>
                        <td><span @class(['ksg-badge', 'bg-ksg-green-50 text-ksg-green ring-ksg-green/30' => $s->is_active, 'bg-neutral-100 text-neutral-600 ring-neutral-300' => ! $s->is_active])>{{ $s->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td class="whitespace-nowrap text-neutral-600">{{ $s->last_login_at?->format('j M Y H:i') ?? 'Never' }}</td>
                        <td class="whitespace-nowrap text-right">
                            <a href="{{ route('admin.staff.edit', $s) }}" class="ksg-link text-sm">Edit</a>
                            @unless ($s->is(auth()->user()))
                                <form method="POST" action="{{ route('admin.staff.toggle', $s) }}" class="ml-3 inline" data-confirm="{{ $s->is_active ? 'Deactivate '.$s->name.'? They will be signed out immediately and cannot sign in.' : 'Reactivate '.$s->name.'?' }}">
                                    @csrf<button @class(['text-sm font-medium hover:underline', 'text-red-700' => $s->is_active, 'text-ksg-green' => ! $s->is_active])>{{ $s->is_active ? 'Deactivate' : 'Activate' }}</button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9"><x-empty title="No staff match your search" /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-neutral-100 px-5 py-3">{{ $staff->links() }}</div>
    </section>
@endsection
