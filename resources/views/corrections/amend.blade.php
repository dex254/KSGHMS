@extends('layouts.app')
@section('title', 'Apply Amendment')
@section('breadcrumbs')
    <x-crumb :href="route('corrections.index')">Corrections</x-crumb>
    <x-crumb :href="route('corrections.show', $correction)">{{ $correction->reference }}</x-crumb>
    <x-crumb>Apply amendment</x-crumb>
@endsection
@section('content')
    @php $record = $correction->record; $approved = collect($fields)->only(array_keys($correction->proposed_values))->all(); @endphp
    <x-page-header title="Apply Approved Amendment" :eyebrow="$correction->record_reference"
                   :subtitle="'Approved by '.$correction->decider->name.' on '.$correction->decided_at->format('j M Y H:i').'. Only the approved fields can be changed; the original values are kept in the amendment history.'" />
    <form method="POST" action="{{ route('corrections.apply', $correction) }}" class="space-y-5">
        @csrf
        <x-form-section title="Amended values">
            @error('values')<p class="mb-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ $message }}</p>@enderror
            @error('proposed')<p class="mb-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ $message }}</p>@enderror
            @include('corrections._values', [
                'fields' => $approved, 'originals' => $record->correctableValues(), 'defaults' => $correction->proposed_values,
                'inputLabel' => 'Amended value', 'numeric' => $record->numericCorrectableFields(),
            ])
        </x-form-section>
        <div class="flex gap-2">
            <button class="ksg-btn-primary" data-confirm="Apply this amendment to {{ $correction->record_reference }}?">Apply amendment</button>
            <a href="{{ route('corrections.show', $correction) }}" class="ksg-btn-secondary">Cancel</a>
        </div>
    </form>
@endsection
