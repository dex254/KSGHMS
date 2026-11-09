@extends('layouts.app')
@section('title', $module->label())
@section('breadcrumbs')
    <x-crumb>{{ $module->label() }}</x-crumb>
@endsection
@section('content')
    @php $prefix = $module->routePrefix(); @endphp
    <x-page-header :title="$module === \App\Enums\OperationalModule::Conference ? 'Conference Management' : $module->label().' Management'"
                   :subtitle="$period->label.' · submitted records only in the figures below'">
        <x-slot:actions>
            @if ($canCreate)
                <a href="{{ route($prefix.'.create') }}" class="ksg-btn-primary">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10.75 4.75a.75.75 0 00-1.5 0v4.5h-4.5a.75.75 0 000 1.5h4.5v4.5a.75.75 0 001.5 0v-4.5h4.5a.75.75 0 000-1.5h-4.5v-4.5z"/></svg>
                    {{ match ($module) {
                        \App\Enums\OperationalModule::Catering => 'New daily catering report',
                        \App\Enums\OperationalModule::Housekeeping => 'New daily housekeeping report',
                        \App\Enums\OperationalModule::Hospitality => 'New hospitality record',
                        \App\Enums\OperationalModule::Conference => 'Register conference',
                    } }}
                </a>
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-period-filter :action="route($prefix.'.index')" :period="$period" :campuses="$campusOptions" :multiple="false">
        <x-slot:extra>
            <div class="w-full sm:w-44">
                <label class="ksg-label text-xs" for="f_status">Status</label>
                <select id="f_status" name="status" class="ksg-input mt-1 py-2">
                    <option value="">All statuses</option>
                    @foreach (\App\Enums\RecordStatus::options() as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="w-full sm:w-44">
                <label class="ksg-label text-xs" for="f_q">Reference</label>
                <input id="f_q" name="q" value="{{ request('q') }}" class="ksg-input mt-1 py-2" placeholder="e.g. CAT-LK">
            </div>
        </x-slot:extra>
    </x-period-filter>

    <section class="mt-6" aria-label="Module dashboard">
        @include('operations.'.$module->value.'._stats', ['section' => $section])
    </section>

    <section class="mt-6 ksg-card" aria-labelledby="records-heading">
        <div class="flex items-center justify-between px-5 py-4">
            <h2 id="records-heading" class="font-semibold">Records</h2>
            <span class="text-xs text-neutral-500">{{ $records->total() }} record(s)</span>
        </div>
        @if ($records->isEmpty())
            <x-empty title="No records for this period" :message="$canCreate ? 'Use the button above to enter a new record.' : null" class="border-t border-neutral-100" />
        @else
            <div class="ksg-table-wrap border-t border-neutral-100">
                <table class="ksg-table">
                    <thead><tr>
                        <th>Reference</th><th>Date</th><th>Campus</th>
                        @include('operations.'.$module->value.'._columns', ['head' => true])
                        <th>Status</th><th>Submitted by</th><th><span class="sr-only">Actions</span></th>
                    </tr></thead>
                    <tbody>
                    @foreach ($records as $record)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ $record->url() }}" class="ksg-link">{{ $record->reference }}</a></td>
                            <td class="whitespace-nowrap tabular-nums">{{ $record->reporting_date->format('j M Y') }}</td>
                            <td class="whitespace-nowrap">{{ $record->campus->name }}</td>
                            @include('operations.'.$module->value.'._columns', ['head' => false])
                            <td><x-status-badge :status="$record->status" :locked="$record->isLocked()" :late="$record->is_late" /></td>
                            <td class="whitespace-nowrap text-neutral-600">{{ $record->submitter?->name ?? '—' }}</td>
                            <td class="whitespace-nowrap text-right">
                                <a href="{{ $record->url() }}" class="ksg-link text-xs">View</a>
                                @can('update', $record)
                                    <a href="{{ route($prefix.'.edit', $record) }}" class="ksg-link ml-3 text-xs">{{ $record->isDraft() ? 'Continue' : 'Edit' }}</a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-neutral-100 px-5 py-3">{{ $records->links() }}</div>
        @endif
    </section>
@endsection
