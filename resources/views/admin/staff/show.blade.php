@extends('layouts.app')
@section('title', $staff->name)
@section('breadcrumbs')
    <x-crumb :href="route('admin.staff.index')">Staff Management</x-crumb>
    <x-crumb>{{ $staff->name }}</x-crumb>
@endsection
@section('content')
    <x-page-header :title="$staff->name" :eyebrow="$staff->staff_number ?? 'Staff record'" :subtitle="$staff->job_title.($staff->department ? ' · '.$staff->department : '')">
        <x-slot:actions>
            <a href="{{ route('admin.staff.edit', $staff) }}" class="ksg-btn-primary">Edit staff &amp; access</a>
            @unless ($staff->is(auth()->user()))
                <form method="POST" action="{{ route('admin.staff.toggle', $staff) }}" data-confirm="{{ $staff->is_active ? 'Deactivate '.$staff->name.'? They will be signed out immediately and cannot sign in.' : 'Reactivate '.$staff->name.'?' }}">
                    @csrf<button class="{{ $staff->is_active ? 'ksg-btn-danger' : 'ksg-btn-secondary' }}">{{ $staff->is_active ? 'Deactivate account' : 'Activate account' }}</button>
                </form>
            @endunless
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-3">
        <section class="ksg-card p-5 xl:col-span-2">
            <h2 class="font-semibold">Staff details</h2>
            <x-dl class="mt-4" :items="[
                'Staff ID' => $staff->id, 'Staff number' => $staff->staff_number, 'Full name' => $staff->name, 'Institutional email' => $staff->email,
                'Telephone' => $staff->phone, 'Department' => $staff->department, 'Designation' => $staff->job_title,
                'Assigned campuses' => $staff->campuses->map(fn ($c) => $c->name.($c->pivot->is_primary ? ' (primary)' : ''))->join(', '),
                'Role Centre' => $staff->roles->where('is_active', true)->map(fn ($r) => $r->roleCentre?->name)->filter()->unique()->join(', '),
                'Roles' => $staff->roles->map(fn ($r) => $r->name.($r->is_active ? '' : ' (retired)'))->join(', '),
                'Individual permissions' => $staff->directPermissions->pluck('key')->join(', '),
                'Account status' => $staff->is_active ? 'Active' : 'Inactive',
                'Last login' => $staff->last_login_at ? $staff->last_login_at->format('j M Y H:i').' from '.$staff->last_login_ip : 'Never',
            ]" />
        </section>
        <section class="ksg-card">
            <h2 class="px-5 py-4 font-semibold">Login history</h2>
            <ul class="divide-y divide-neutral-100 border-t border-neutral-100 text-sm">
                @forelse ($logins as $log)
                    <li class="px-5 py-2.5"><span @class(['font-medium', 'text-red-700' => in_array($log->action, ['login_failed', 'login_rejected'], true)])>{{ \Illuminate\Support\Str::headline($log->action) }}</span>
                        <span class="block text-xs text-neutral-500">{{ $log->created_at->format('j M Y H:i') }} · {{ $log->ip_address ?? 'unknown IP' }}</span></li>
                @empty
                    <li class="px-5 py-4 text-neutral-500">No sign-ins recorded.</li>
                @endforelse
            </ul>
        </section>
    </div>

    <section class="mt-6 ksg-card">
        <h2 class="px-5 py-4 font-semibold">Operational activity</h2>
        @include('partials.activity-table', ['entries' => $activity, 'showRecord' => true])
    </section>
    <section class="mt-6 ksg-card">
        <h2 class="px-5 py-4 font-semibold">Changes to this account</h2>
        @if ($changes->isEmpty())
            <x-empty title="No access changes recorded" class="border-t border-neutral-100 py-8" />
        @else
            <ul class="divide-y divide-neutral-100 border-t border-neutral-100 text-sm">
                @foreach ($changes as $c)
                    <li class="px-5 py-3">
                        <p><span class="font-medium">{{ $c->description }}</span> <span class="text-neutral-500">by {{ $c->staff_name }} · {{ $c->created_at->format('j M Y H:i') }}</span></p>
                        @foreach ($c->new_values ?? [] as $field => $new)
                            <p class="mt-0.5 text-xs text-neutral-600">{{ \Illuminate\Support\Str::headline($field) }}: <s class="text-neutral-400">{{ is_array($c->old_values[$field] ?? null) ? implode(', ', $c->old_values[$field]) ?: '—' : ($c->old_values[$field] ?? '—') }}</s> → {{ is_array($new) ? implode(', ', $new) ?: '—' : (is_bool($new) ? ($new ? 'yes' : 'no') : $new) }}</p>
                        @endforeach
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
