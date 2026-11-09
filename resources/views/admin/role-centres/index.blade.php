@extends('layouts.app')
@section('title', 'Role Centres & Permissions')
@section('breadcrumbs')<x-crumb>Role Centres &amp; Permissions</x-crumb>@endsection
@section('content')
    <x-page-header title="Role Centres & Permissions" subtitle="Each role belongs to a Role Centre, which sets the dashboard and the modules shown. Permissions decide what the user can actually do.">
        <x-slot:actions>
            <a href="{{ route('admin.roles.create') }}" class="ksg-btn-secondary">New role</a>
            <a href="{{ route('admin.role-centres.create') }}" class="ksg-btn-primary">New Role Centre</a>
        </x-slot:actions>
    </x-page-header>
    <div class="space-y-4">
        @foreach ($centres as $centre)
            <section @class(['ksg-card', 'opacity-60' => ! $centre->is_active])>
                <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h2 class="font-semibold">{{ $centre->name }} @unless ($centre->is_active)<span class="ksg-badge ml-2 bg-neutral-100 text-neutral-600 ring-neutral-300">Inactive</span>@endunless</h2>
                        <p class="text-sm text-neutral-500">{{ $centre->description }} · priority {{ $centre->priority }}</p>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach ($centre->modules ?? [] as $key)
                                @php $key = is_array($key) ? ($key['key'] ?? '') : $key; @endphp
                                <span class="rounded-md bg-ksg-cream px-2 py-0.5 text-xs text-neutral-700 ring-1 ring-neutral-200">{{ $modules[$key]['label'] ?? $key }}</span>
                            @endforeach
                        </div>
                    </div>
                    <a href="{{ route('admin.role-centres.edit', $centre) }}" class="ksg-btn-secondary shrink-0">Configure</a>
                </div>
                @if ($centre->roles->isNotEmpty())
                    <div class="ksg-table-wrap border-t border-neutral-100">
                        <table class="ksg-table">
                            <thead><tr><th>Role</th><th class="text-right">Staff</th><th>Permissions</th><th></th></tr></thead>
                            <tbody>
                            @foreach ($centre->roles as $role)
                                <tr>
                                    <td class="whitespace-nowrap font-medium">{{ $role->name }} @unless ($role->is_active)<span class="text-xs text-neutral-500">(inactive)</span>@endunless</td>
                                    <td class="text-right">{{ $role->users_count }}</td>
                                    <td class="text-xs text-neutral-600">{{ $role->key === 'super-admin' ? 'All permissions' : ($role->permissions->pluck('key')->join(', ') ?: 'None — assign per staff member') }}</td>
                                    <td class="text-right"><a href="{{ route('admin.roles.edit', $role) }}" class="ksg-link text-xs">Edit</a></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endforeach
    </div>
@endsection
