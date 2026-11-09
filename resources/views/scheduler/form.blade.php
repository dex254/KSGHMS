@extends('layouts.app')
@section('title', $schedule->exists ? 'Edit schedule' : 'New schedule')
@section('breadcrumbs')
    <x-crumb :href="route('scheduler.index')">Report Scheduler</x-crumb>
    <x-crumb>{{ $schedule->exists ? $schedule->name : 'New schedule' }}</x-crumb>
@endsection
@section('content')
    <x-page-header :title="$schedule->exists ? 'Edit report schedule' : 'New report schedule'" />
    @php $recipients = $schedule->recipients ?? []; @endphp
    <form method="POST" action="{{ $schedule->exists ? route('scheduler.update', $schedule) : route('scheduler.store') }}" class="space-y-5">
        @csrf @if ($schedule->exists) @method('PUT') @endif
        <x-form-section title="Report">
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <x-field name="name" label="Report name" required :value="$schedule->name" span="sm:col-span-2 lg:col-span-1" />
                <x-field type="select" name="report_type" label="Report type" required :value="$schedule->report_type" :options="$types" :placeholder="false" />
                <x-field type="select" name="period" label="Reporting period" required :value="$schedule->period" :options="\App\Models\ReportSchedule::PERIODS" :placeholder="false" />
                <x-field type="select" name="template" label="Report template" :value="$schedule->template ?? 'standard'" :options="['standard' => 'Standard institutional report']" :placeholder="false" />
            </div>
            <fieldset class="mt-5">
                <legend class="ksg-label">Modules to include</legend>
                <p class="text-xs text-neutral-500">Leave all unticked to include every module.</p>
                <div class="mt-2 flex flex-wrap gap-4">
                    @foreach (\App\Enums\OperationalModule::options() as $v => $l)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="modules[]" value="{{ $v }}" @checked(in_array($v, old('modules', $schedule->modules ?? []), true)) class="rounded border-neutral-300 text-ksg-green">{{ $l }}</label>
                    @endforeach
                </div>
            </fieldset>
        </x-form-section>

        <x-form-section title="Campuses">
            <div class="flex flex-wrap gap-5 text-sm">
                <label class="flex items-center gap-2"><input type="hidden" name="individual_reports" value="0"><input type="checkbox" name="individual_reports" value="1" @checked(old('individual_reports', $schedule->individual_reports)) class="rounded border-neutral-300 text-ksg-green">Individual report per campus</label>
                <label class="flex items-center gap-2"><input type="hidden" name="consolidated_report" value="0"><input type="checkbox" name="consolidated_report" value="1" @checked(old('consolidated_report', $schedule->consolidated_report)) class="rounded border-neutral-300 text-ksg-green">Consolidated report</label>
            </div>
            <p class="mt-4 text-xs text-neutral-500">Campus selection — leave all unticked for all active campuses.</p>
            <div class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($campuses as $c)
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="campus_ids[]" value="{{ $c->id }}" @checked(in_array($c->id, array_map('intval', old('campus_ids', $schedule->campus_ids ?? [])), true)) class="rounded border-neutral-300 text-ksg-green">{{ $c->name }}</label>
                @endforeach
            </div>
        </x-form-section>

        <x-form-section title="Delivery">
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <x-field type="select" name="frequency" label="Delivery schedule" required :value="$schedule->frequency" :options="\App\Models\ReportSchedule::FREQUENCIES" :placeholder="false" />
                <x-field type="time" name="delivery_time" label="Delivery time" required :value="$schedule->delivery_time" help="Africa/Nairobi" />
                <x-field type="select" name="day_of_week" label="Day of week (weekly)" :value="$schedule->day_of_week" :options="[1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 0 => 'Sunday']" />
                <x-field type="number" name="day_of_month" label="Day of month (monthly+)" :value="$schedule->day_of_month" help="1–28, default 1" />
            </div>
            <fieldset class="mt-5">
                <legend class="ksg-label">Formats <span class="text-red-600">*</span></legend>
                <div class="mt-2 flex gap-5 text-sm">
                    @foreach (['xlsx' => 'Excel (.xlsx)', 'pdf' => 'PDF', 'csv' => 'CSV'] as $v => $l)
                        <label class="flex items-center gap-2"><input type="checkbox" name="formats[]" value="{{ $v }}" @checked(in_array($v, old('formats', $schedule->formats ?? []), true)) class="rounded border-neutral-300 text-ksg-green">{{ $l }}</label>
                    @endforeach
                </div>
                @error('formats')<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
            </fieldset>
            <label class="mt-5 flex items-center gap-2 text-sm font-medium"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $schedule->is_active)) class="rounded border-neutral-300 text-ksg-green">Schedule is active</label>
        </x-form-section>

        <x-form-section title="Recipients">
            @error('recipient_roles')<p class="mb-3 text-sm text-red-700">{{ $message }}</p>@enderror
            <div class="grid gap-6 lg:grid-cols-3">
                <fieldset>
                    <legend class="ksg-label">By role</legend>
                    <div class="mt-2 space-y-1.5">
                        @foreach ($roles as $role)
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="recipient_roles[]" value="{{ $role->key }}" @checked(in_array($role->key, old('recipient_roles', $recipients['roles'] ?? []), true)) class="rounded border-neutral-300 text-ksg-green">{{ $role->name }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <div>
                    <label for="recipient_users" class="ksg-label">Individual staff</label>
                    <select id="recipient_users" name="recipient_users[]" multiple size="8" class="ksg-input mt-2">
                        @foreach ($staff as $s)<option value="{{ $s->id }}" @selected(in_array($s->id, array_map('intval', old('recipient_users', $recipients['users'] ?? [])), true))>{{ $s->name }}</option>@endforeach
                    </select>
                    <p class="mt-1 text-xs text-neutral-500">Hold Ctrl / Cmd to select several.</p>
                </div>
                <x-field type="textarea" name="recipient_emails" label="Other email addresses" :value="implode(', ', $recipients['emails'] ?? [])" rows="5" help="Separate with commas or new lines." />
            </div>
        </x-form-section>

        <div class="flex gap-2"><button class="ksg-btn-primary">Save schedule</button><a href="{{ route('scheduler.index') }}" class="ksg-btn-secondary">Cancel</a></div>
    </form>
@endsection
