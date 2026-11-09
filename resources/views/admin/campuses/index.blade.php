@extends('layouts.app')
@section('title', 'Campus Management')
@section('breadcrumbs')<x-crumb>Campus Management</x-crumb>@endsection
@section('content')
    <x-page-header title="Campus Management" subtitle="Register and configure campuses. Deactivating a campus keeps all of its historical records.">
        <x-slot:actions><a href="{{ route('admin.campuses.create') }}" class="ksg-btn-primary">Register campus</a></x-slot:actions>
    </x-page-header>
    <form method="GET" class="mb-4 flex gap-2"><input name="q" value="{{ request('q') }}" placeholder="Search name or code" class="ksg-input max-w-sm py-2"><button class="ksg-btn-secondary">Search</button></form>
    <section class="ksg-card">
        <div class="ksg-table-wrap">
            <table class="ksg-table">
                <thead><tr><th>Code</th><th>Campus</th><th>Location</th><th>Housekeeper</th><th>Administrator</th><th class="text-right">Staff</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                @foreach ($campuses as $campus)
                    <tr>
                        <td class="font-mono text-xs">{{ $campus->code }}</td>
                        <td><a href="{{ route('campuses.show', $campus) }}" class="ksg-link">{{ $campus->name }}</a></td>
                        <td>{{ $campus->location ?? '—' }}</td>
                        <td>{{ $campus->housekeeper?->name ?? '—' }}</td>
                        <td>{{ $campus->administrator?->name ?? '—' }}</td>
                        <td class="text-right">{{ $campus->users_count }}</td>
                        <td><span @class(['ksg-badge', 'bg-ksg-green-50 text-ksg-green ring-ksg-green/30' => $campus->is_active, 'bg-neutral-100 text-neutral-600 ring-neutral-300' => ! $campus->is_active])>{{ $campus->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td class="whitespace-nowrap text-right">
                            <a href="{{ route('admin.campuses.edit', $campus) }}" class="ksg-link text-xs">Edit</a>
                            <form method="POST" action="{{ route('admin.campuses.toggle', $campus) }}" class="ml-3 inline" data-confirm="{{ $campus->is_active ? 'Deactivate '.$campus->name.'? Staff will no longer be able to enter records for it. Historical records are kept.' : 'Activate '.$campus->name.'?' }}">
                                @csrf<button class="ksg-link text-xs {{ $campus->is_active ? '!text-red-700' : '' }}">{{ $campus->is_active ? 'Deactivate' : 'Activate' }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection
