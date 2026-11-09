@extends('layouts.app')
@section('title', $role->exists ? $role->name : 'New role')
@section('breadcrumbs')
    <x-crumb :href="route('admin.role-centres.index')">Role Centres</x-crumb>
    <x-crumb>{{ $role->exists ? $role->name : 'New role' }}</x-crumb>
@endsection
@section('content')
    <x-page-header :title="$role->exists ? 'Edit role: '.$role->name : 'New role'" />
    @php $selected = array_map('intval', old('permissions', $role->exists ? $role->permissions->pluck('id')->all() : [])); @endphp
    <form method="POST" action="{{ $role->exists ? route('admin.roles.update', $role) : route('admin.roles.store') }}" class="space-y-5">
        @csrf @if ($role->exists) @method('PUT') @endif
        <x-form-section title="Role">
            <div class="grid gap-5 sm:grid-cols-3">
                <x-field name="name" label="Role name" required :value="$role->name" />
                <x-field type="select" name="role_centre_id" label="Role Centre" required :value="$role->role_centre_id" :options="$centres->pluck('name', 'id')" />
                <label class="flex items-center gap-2 pt-7 text-sm font-medium"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $role->is_active)) class="rounded border-neutral-300 text-ksg-green">Active</label>
                <x-field type="textarea" name="description" label="Description" :value="$role->description" span="sm:col-span-3" rows="2" />
            </div>
            @error('is_active')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
        </x-form-section>
        <x-form-section title="Permissions" :description="$role->key === 'super-admin' ? 'The Super Administrator always holds every permission.' : null">
            <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($permissions as $group => $items)
                    <fieldset>
                        <legend class="text-sm font-semibold text-ksg-brown">{{ $group ?: 'Other' }}</legend>
                        <div class="mt-2 space-y-1.5">
                            @foreach ($items as $p)
                                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="permissions[]" value="{{ $p->id }}" @checked(in_array($p->id, $selected, true)) class="mt-0.5 rounded border-neutral-300 text-ksg-green"><span>{{ $p->name }}<span class="block font-mono text-[11px] text-neutral-400">{{ $p->key }}</span></span></label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            </div>
        </x-form-section>
        <div class="flex gap-2"><button class="ksg-btn-primary">Save role</button><a href="{{ route('admin.role-centres.index') }}" class="ksg-btn-secondary">Cancel</a></div>
    </form>
@endsection
