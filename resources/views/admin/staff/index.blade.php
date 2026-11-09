@extends('layouts.app')
@section('title', 'Staff Management')
@section('breadcrumbs')<x-crumb>Staff Management</x-crumb>@endsection
@section('content')
    <x-page-header title="Staff Management" subtitle="Staff records come from the KSG staff register. Here you manage their system access: Role Centre, campuses and permissions." />
    <form method="GET" class="ksg-card mb-6 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-6">
        <div class="lg:col-span-2"><label class="ksg-label text-xs" for="q">Search</label><input id="q" name="q" value="{{ request('q') }}" placeholder="Name, email, staff no. or department" class="ksg-input mt-1 py-2"></div>
        <div><label class="ksg-label text-xs" for="campus">Campus</label><select id="campus" name="campus_id" class="ksg-input mt-1 py-2"><option value="">All</option>@foreach ($campuses as $c)<option value="{{ $c->id }}" @selected((int) request('campus_id') === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        <div><label class="ksg-label text-xs" for="role">Role</label><select id="role" name="role_id" class="ksg-input mt-1 py-2"><option value="">All</option>@foreach ($roles as $r)<option value="{{ $r->id }}" @selected((int) request('role_id') === $r->id)>{{ $r->name }}{{ $r->is_active ? '' : ' (retired)' }}</option>@endforeach</select></div>
        <div><label class="ksg-label text-xs" for="access">System access</label><select id="access" name="access" class="ksg-input mt-1 py-2"><option value="">All</option><option value="assigned" @selected(request('access') === 'assigned')>Has a role</option><option value="none" @selected(request('access') === 'none')>No role</option></select></div>
        <div class="flex items-end gap-2"><button class="ksg-btn-primary">Search</button><a href="{{ route('admin.staff.index') }}" class="ksg-btn-secondary">Reset</a></div>
    </form>
    <section class="ksg-card">
        <div class="ksg-table-wrap">
            <table class="ksg-table">
                <thead><tr><th>Name</th><th>Staff no.</th><th>Email</th><th>Department</th><th>Roles</th><th>Campuses</th><th>Status</th><th>Last login</th></tr></thead>
                <tbody>
                @forelse ($staff as $s)
                    <tr>
                        <td class="whitespace-nowrap"><a class="ksg-link" href="{{ route('admin.staff.show', $s) }}">{{ $s->name }}</a></td>
                        <td class="font-mono text-xs">{{ $s->staff_number ?? '—' }}</td>
                        <td>{{ $s->email }}</td>
                        <td>{{ $s->department ?? '—' }}</td>
                        <td>{{ $s->roles->pluck('name')->join(', ') ?: '—' }}</td>
                        <td>{{ $s->campuses->pluck('code')->join(', ') ?: '—' }}</td>
                        <td><span @class(['ksg-badge', 'bg-ksg-green-50 text-ksg-green ring-ksg-green/30' => $s->is_active, 'bg-neutral-100 text-neutral-600 ring-neutral-300' => ! $s->is_active])>{{ $s->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td class="whitespace-nowrap text-neutral-600">{{ $s->last_login_at?->format('j M Y H:i') ?? 'Never' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-empty title="No staff match your search" /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-neutral-100 px-5 py-3">{{ $staff->links() }}</div>
    </section>
@endsection
