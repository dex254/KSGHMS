@extends('layouts.app')
@section('title', $centre->exists ? $centre->name : 'New Role Centre')
@section('breadcrumbs')
    <x-crumb :href="route('admin.role-centres.index')">Role Centres</x-crumb>
    <x-crumb>{{ $centre->exists ? $centre->name : 'New' }}</x-crumb>
@endsection
@section('content')
    <x-page-header :title="$centre->exists ? 'Configure '.$centre->name : 'New Role Centre'" subtitle="Choose the modules this Role Centre offers. A module only appears for users who also hold one of its permissions." />
    @php $selected = collect(old('modules', $centre->modules ?? []))->map(fn ($m) => is_array($m) ? ($m['key'] ?? null) : $m)->filter()->all(); @endphp
    <form method="POST" action="{{ $centre->exists ? route('admin.role-centres.update', $centre) : route('admin.role-centres.store') }}" class="space-y-5">
        @csrf @if ($centre->exists) @method('PUT') @endif
        <x-form-section title="Role Centre">
            <div class="grid gap-5 sm:grid-cols-3">
                <x-field name="name" label="Name" required :value="$centre->name" />
                <x-field type="number" name="priority" label="Priority" required :value="$centre->priority" help="Lower number wins when a user has several roles." />
                <label class="flex items-center gap-2 pt-7 text-sm font-medium"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $centre->is_active)) class="rounded border-neutral-300 text-ksg-green">Active</label>
                <x-field type="textarea" name="description" label="Description" :value="$centre->description" span="sm:col-span-3" rows="2" />
            </div>
        </x-form-section>
        <x-form-section title="Modules">
            @foreach (collect($modules)->groupBy(fn ($m) => $m['group'] ?? 'General', true) as $group => $items)
                <fieldset class="mb-4">
                    <legend class="text-sm font-semibold text-ksg-brown">{{ $group }}</legend>
                    <div class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($items as $key => $module)
                            <label class="flex items-start gap-2 rounded-lg border border-neutral-200 px-3 py-2 text-sm has-[:checked]:border-ksg-green has-[:checked]:bg-ksg-green-50">
                                <input type="checkbox" name="modules[]" value="{{ $key }}" @checked(in_array($key, $selected, true)) class="mt-0.5 rounded border-neutral-300 text-ksg-green">
                                <span>{{ $module['label'] }}<span class="block text-[11px] text-neutral-500">{{ $module['permissions'] ? implode(' or ', $module['permissions']) : 'Everyone' }}</span></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
        </x-form-section>
        <div class="flex gap-2"><button class="ksg-btn-primary">Save</button><a href="{{ route('admin.role-centres.index') }}" class="ksg-btn-secondary">Cancel</a></div>
    </form>
@endsection
