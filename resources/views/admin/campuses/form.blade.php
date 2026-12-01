@extends('layouts.app')
@section('title', $campus->exists ? 'Edit '.$campus->name : 'Register campus')
@section('breadcrumbs')
    <x-crumb :href="route('admin.campuses.index')">Campus Management</x-crumb>
    <x-crumb>{{ $campus->exists ? $campus->name : 'Register campus' }}</x-crumb>
@endsection
@section('content')
    <x-page-header :title="$campus->exists ? 'Edit campus' : 'Register campus'" :eyebrow="$campus->code" />
    <form method="POST" action="{{ $campus->exists ? route('admin.campuses.update', $campus) : route('admin.campuses.store') }}" class="space-y-5">
        @csrf @if ($campus->exists) @method('PUT') @endif
        <x-form-section title="Campus registration">
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <x-field name="name" label="Campus name" required :value="$campus->name" />
                <x-field name="code" label="Campus code" required :value="$campus->code" help="Unique short code, e.g. LK. Used in record references." />
                <x-field name="location" label="Physical location" :value="$campus->location" />
                <x-field type="select" name="administrator_id" label="Campus administrator" :value="$campus->administrator_id" :options="$staff->pluck('name', 'id')" />
                <x-field type="select" name="housekeeper_id" label="Assigned housekeeper" :value="$campus->housekeeper_id" :options="$staff->pluck('name', 'id')" />
                <x-field type="email" name="contact_email" label="Contact email" :value="$campus->contact_email" />
                <x-field name="contact_phone" label="Contact telephone" :value="$campus->contact_phone" />
                <x-field type="textarea" name="description" label="Campus description" :value="$campus->description" span="sm:col-span-2" />
            </div>
        </x-form-section>
        <x-form-section title="Reporting requirements" description="Required modules are monitored by the compliance engine; optional modules are never counted as missing.">
            <div class="ksg-table-wrap">
                <table class="ksg-table">
                    <thead><tr><th>Module</th><th>Required</th><th>Frequency</th><th>Effective from</th></tr></thead>
                    <tbody>
                    @foreach (\App\Enums\OperationalModule::cases() as $m)
                        @php $req = $campus->exists ? $campus->requirementFor($m) : null; $required = old("requirements.{$m->value}.is_required", $req?->is_required ?? $m->isDailyReport()); @endphp
                        <tr>
                            <td class="font-medium">{{ $m->label() }}</td>
                            <td><input type="hidden" name="requirements[{{ $m->value }}][is_required]" value="0">
                                <input type="checkbox" name="requirements[{{ $m->value }}][is_required]" value="1" @checked($required) class="h-5 w-5 rounded border-neutral-300 text-ksg-green" aria-label="{{ $m->label() }} required"></td>
                            <td><select name="requirements[{{ $m->value }}][frequency]" class="ksg-input w-40 py-1.5" aria-label="{{ $m->label() }} frequency">
                                <option value="daily" @selected(($req?->frequency ?? 'daily') === 'daily')>Every day</option>
                                <option value="weekdays" @selected($req?->frequency === 'weekdays')>Weekdays only</option></select></td>
                            <td class="text-neutral-500">{{ $req?->effective_from?->format('j M Y') ?? 'On save' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </x-form-section>
        @if ($campus->exists)
            <x-form-section title="Hostels" description="Housekeepers add a hostel the first time they report on it. Only administrators can rename hostels or change their room categories, which set the rates their rooms are charged at.">
                @if ($campus->hostels->isEmpty())
                    <p class="text-sm text-neutral-500">No hostels have been recorded for {{ $campus->name }} yet.</p>
                @else
                    <div class="ksg-table-wrap">
                        <table class="ksg-table">
                            <thead><tr><th>Hostel name</th><th>Room categories</th></tr></thead>
                            <tbody>
                            @foreach ($campus->hostels as $hostel)
                                @php
                                    $chosen = collect(old("hostels.{$hostel->id}.categories", $hostel->categories->pluck('id')->all()))->map(fn ($id) => (int) $id);
                                    $nameError = $errors->first("hostels.{$hostel->id}.name");
                                    $categoryError = $errors->first("hostels.{$hostel->id}.categories");
                                @endphp
                                <tr>
                                    <td class="align-top">
                                        <label class="sr-only" for="hostel_{{ $hostel->id }}">Name of hostel {{ $loop->iteration }}</label>
                                        <input id="hostel_{{ $hostel->id }}" name="hostels[{{ $hostel->id }}][name]" value="{{ old("hostels.{$hostel->id}.name", $hostel->name) }}" maxlength="120"
                                               class="ksg-input w-64 py-2" @if ($nameError) aria-invalid="true" @endif>
                                        @if ($nameError)<p class="mt-1 text-xs text-red-700">{{ $nameError }}</p>@endif
                                    </td>
                                    <td>
                                        <fieldset class="flex flex-wrap gap-x-4 gap-y-1">
                                            <legend class="sr-only">Room categories of {{ $hostel->name }}</legend>
                                            @foreach ($roomCategories as $categoryId => $categoryName)
                                                <label class="flex items-center gap-1.5 text-sm">
                                                    <input type="checkbox" name="hostels[{{ $hostel->id }}][categories][]" value="{{ $categoryId }}" @checked($chosen->contains($categoryId)) class="rounded border-neutral-300 text-ksg-green">
                                                    {{ $categoryName }}
                                                </label>
                                            @endforeach
                                        </fieldset>
                                        @if ($categoryError)<p class="mt-1 text-xs text-red-700">{{ $categoryError }}</p>@endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-form-section>
        @endif
        <div class="flex gap-2"><button class="ksg-btn-primary">Save campus</button><a href="{{ $campus->exists ? route('campuses.show', $campus) : route('admin.campuses.index') }}" class="ksg-btn-secondary">Cancel</a></div>
    </form>

    @if ($campus->exists)
        <section class="ksg-card mt-8" aria-labelledby="staff-heading">
            <div class="px-5 py-4">
                <h2 id="staff-heading" class="font-semibold">Assign staff</h2>
                <p class="text-sm text-neutral-500">Staff assigned here can enter and view records for {{ $campus->name }}, according to their Role Centre.</p>
            </div>
            <form method="POST" action="{{ route('admin.campuses.staff.assign', $campus) }}" class="flex flex-wrap items-end gap-3 border-t border-neutral-100 px-5 py-4">
                @csrf
                <div class="w-full sm:w-80">
                    <label for="assign_user" class="ksg-label text-xs">Staff member</label>
                    <select id="assign_user" name="user_id" class="ksg-input mt-1 py-2" required>
                        <option value="">Select…</option>
                        @foreach ($staff->whereNotIn('id', $campus->users->pluck('id')) as $s)<option value="{{ $s->id }}">{{ $s->name }} · {{ $s->email }}</option>@endforeach
                    </select>
                </div>
                <label class="flex items-center gap-2 pb-2 text-sm"><input type="hidden" name="is_primary" value="0"><input type="checkbox" name="is_primary" value="1" class="rounded border-neutral-300 text-ksg-green">Primary campus</label>
                <button class="ksg-btn-secondary">Assign</button>
            </form>
            <ul class="divide-y divide-neutral-100 border-t border-neutral-100">
                @forelse ($campus->users as $u)
                    <li class="flex items-center justify-between gap-3 px-5 py-2.5 text-sm">
                        <span><a class="ksg-link" href="{{ route('admin.staff.show', $u) }}">{{ $u->name }}</a> <span class="text-neutral-500">{{ $u->email }}</span>@if ($u->pivot->is_primary)<span class="ml-1 text-xs text-ksg-green">primary</span>@endif</span>
                        <form method="POST" action="{{ route('admin.campuses.staff.remove', [$campus, $u]) }}" data-confirm="Remove {{ $u->name }} from {{ $campus->name }}?">@csrf @method('DELETE')<button class="ksg-link text-xs !text-red-700">Remove</button></form>
                    </li>
                @empty
                    <li class="px-5 py-4 text-sm text-neutral-500">No staff assigned yet.</li>
                @endforelse
            </ul>
        </section>
    @endif
@endsection
