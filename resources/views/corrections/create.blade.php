@extends('layouts.app')
@section('title', 'Request Correction')
@section('breadcrumbs')
    <x-crumb :href="route($module->routePrefix().'.index')">{{ $module->label() }}</x-crumb>
    <x-crumb :href="$record->url()">{{ $record->reference }}</x-crumb>
    <x-crumb>Request correction</x-crumb>
@endsection
@section('content')
    <x-page-header title="Correction Request" :eyebrow="$record->reference.' · '.$record->campus->name"
                   subtitle="Enter corrected values only for the fields that are wrong. The request goes to the Head of Housekeeping, Deputy Director of Housekeeping or Super Administrator for approval." />
    <form method="POST" action="{{ route('corrections.store', [$module->value, $record->id]) }}" class="space-y-5">
        @csrf
        <x-form-section title="Original record">
            <x-dl :items="['Record reference' => $record->reference, 'Campus' => $record->campus->name, 'Reporting date' => $record->reporting_date->format('j M Y'),
                'Operational module' => $module->label(), 'Requesting staff member' => auth()->user()->name, 'Request date and time' => now()->format('j M Y, H:i')]" />
        </x-form-section>
        <x-form-section title="Original and proposed values">
            @error('proposed')<p class="mb-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ $message }}</p>@enderror
            @include('corrections._values', [
                'fields' => $record::correctableFields(), 'originals' => $record->correctableValues(), 'defaults' => [],
                'inputLabel' => 'Proposed corrected value', 'numeric' => $record->numericCorrectableFields(),
            ])
        </x-form-section>
        <x-form-section title="Justification">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-field type="textarea" name="reason" label="Reason for correction" required rows="3" />
                <x-field type="textarea" name="explanation" label="Supporting explanation" rows="3" help="Any evidence or context that helps the approving officer." />
            </div>
        </x-form-section>
        <div class="flex gap-2"><button class="ksg-btn-primary">Send for approval</button><a href="{{ $record->url() }}" class="ksg-btn-secondary">Cancel</a></div>
    </form>
@endsection
