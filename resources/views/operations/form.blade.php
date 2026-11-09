@extends('layouts.app')
@php
    $prefix = $module->routePrefix();
    $isNew = ! $record->exists;
    $formTitle = match ($module) {
        \App\Enums\OperationalModule::Catering => 'Daily Catering Entry',
        \App\Enums\OperationalModule::Housekeeping => 'Daily Housekeeping Entry',
        \App\Enums\OperationalModule::Hospitality => 'Hospitality Service Entry',
        \App\Enums\OperationalModule::Conference => 'Conference Registration',
    };
    $campus = $campuses->firstWhere('id', old('campus_id', $record->campus_id)) ?? $record->campus;
@endphp
@section('title', $formTitle)
@section('breadcrumbs')
    <x-crumb :href="route($prefix.'.index')">{{ $module->label() }}</x-crumb>
    @unless ($isNew)<x-crumb :href="$record->url()">{{ $record->reference }}</x-crumb>@endunless
    <x-crumb>{{ $isNew ? 'New' : 'Edit' }}</x-crumb>
@endsection
@section('content')
    <x-page-header :title="$formTitle" :eyebrow="$isNew ? 'New record' : $record->reference"
                   subtitle="Fields marked * are required to submit. You can save a draft at any time and finish it later." />

    @if ($existing)
        <div class="mb-6 flex flex-col gap-3 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 sm:flex-row sm:items-center sm:justify-between" role="alert">
            <span>A {{ strtolower($module->label()) }} report for <strong>{{ $existing->campus->name }}</strong> on <strong>{{ $existing->reporting_date->format('j M Y') }}</strong> already exists ({{ $existing->reference }}, {{ strtolower($existing->status->label()) }}). Only one report is allowed per campus per day.</span>
            <a href="{{ $existing->url() }}" class="ksg-btn-secondary shrink-0">Open existing report</a>
        </div>
    @endif

    @if ($record->status === \App\Enums\RecordStatus::Rejected && $record->rejection_reason)
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <strong>Returned for correction</strong> by {{ $record->rejecter?->name }} on {{ $record->rejected_at?->format('j M Y H:i') }}: {{ $record->rejection_reason }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <p class="font-semibold">Please correct the highlighted fields.</p>
            <ul class="mt-1 list-inside list-disc">
                @foreach (collect($errors->messages())->take(6) as $messages)<li>{{ $messages[0] }}</li>@endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $isNew ? route($prefix.'.store') : route($prefix.'.update', $record) }}" enctype="multipart/form-data" data-calculate novalidate class="space-y-5 pb-28">
        @csrf
        @unless ($isNew) @method('PUT') @endunless

        <x-form-section :title="$module === \App\Enums\OperationalModule::Conference ? 'Conference Information' : ($module === \App\Enums\OperationalModule::Hospitality ? 'Service Information' : 'Reporting Information')" letter="A">
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @if ($isNew && $campuses->count() > 1)
                    <x-field type="select" name="campus_id" label="Campus" required :value="$record->campus_id" :options="$campuses->pluck('name', 'id')" :placeholder="false" />
                @else
                    <div>
                        <span class="ksg-label">Campus</span>
                        <p class="mt-1.5 rounded-lg border border-neutral-200 bg-neutral-50 px-3.5 py-2.5 text-[15px] font-medium">{{ $campus?->name ?? 'No campus assigned' }}</p>
                        @if ($isNew)<input type="hidden" name="campus_id" value="{{ $campus?->id }}">@endif
                        @error('campus_id')<p class="mt-1 text-xs font-medium text-red-700">{{ $message }}</p>@enderror
                    </div>
                @endif

                @if ($isNew)
                    <x-field type="date" name="reporting_date" :label="$module === \App\Enums\OperationalModule::Hospitality ? 'Service date' : 'Reporting date'" required
                             :value="$record->reporting_date" :max="$module === \App\Enums\OperationalModule::Conference ? null : today()->toDateString()" />
                @else
                    <div>
                        <span class="ksg-label">{{ $module === \App\Enums\OperationalModule::Hospitality ? 'Service date' : 'Reporting date' }}</span>
                        <p class="mt-1.5 rounded-lg border border-neutral-200 bg-neutral-50 px-3.5 py-2.5 text-[15px] font-medium">{{ $record->reporting_date->format('l j M Y') }}</p>
                    </div>
                @endif

                @if ($canEnterOnBehalf)
                    <x-field type="select" name="responsible_staff_id" :label="$module === \App\Enums\OperationalModule::Conference ? 'Responsible officer' : ($module === \App\Enums\OperationalModule::Hospitality ? 'Responsible staff member' : 'Reporting officer')"
                             :value="$record->responsible_staff_id ?? auth()->id()" :options="$staffOptions->mapWithKeys(fn ($s) => [$s->id => $s->name.($s->staff_number ? ' ('.$s->staff_number.')' : '')])" :placeholder="false"
                             help="Choose another officer only when entering on their behalf." />
                @else
                    <div>
                        <span class="ksg-label">{{ $module === \App\Enums\OperationalModule::Conference ? 'Responsible officer' : 'Reporting officer' }}</span>
                        <p class="mt-1.5 rounded-lg border border-neutral-200 bg-neutral-50 px-3.5 py-2.5 text-[15px] font-medium">{{ $record->responsibleStaff?->name ?? auth()->user()->name }}</p>
                    </div>
                @endif

                <div>
                    <span class="ksg-label">Entered by</span>
                    <p class="mt-1.5 rounded-lg border border-ksg-green/20 bg-ksg-green-50 px-3.5 py-2.5 text-[15px] font-medium text-ksg-green">{{ auth()->user()->name }}</p>
                    <p class="mt-1 text-xs text-neutral-500">Recorded automatically from your sign-in.</p>
                </div>
            </div>

            @includeIf('operations.'.$module->value.'._fields-a')
        </x-form-section>

        @include('operations.'.$module->value.'._fields')

        {{-- Persistent actions --}}
        <div class="fixed inset-x-0 bottom-0 z-30 border-t border-neutral-200 bg-white/95 backdrop-blur">
            <div class="mx-auto flex max-w-[90rem] flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <p class="hidden text-xs text-neutral-500 sm:block">
                    {{ $campus?->name }} · {{ $record->reporting_date?->format('j M Y') }} · {{ auth()->user()->name }}
                    @unless ($isNew) · Status: {{ $record->status->label() }} @endunless
                </p>
                <div class="flex gap-2">
                    <a href="{{ $isNew ? route($prefix.'.index') : $record->url() }}" class="ksg-btn-secondary flex-1 sm:flex-none">Cancel</a>
                    @if ($isNew || $record->isDraft())
                        <button type="submit" name="intent" value="draft" class="ksg-btn-secondary flex-1 sm:flex-none">Save as draft</button>
                    @endif
                    <button type="submit" name="intent" value="submit" class="ksg-btn-primary flex-1 sm:flex-none">
                        {{ ! $isNew && ! $record->isDraft() && $record->status !== \App\Enums\RecordStatus::Rejected ? 'Save changes' : 'Submit report' }}
                    </button>
                </div>
            </div>
        </div>
    </form>
@endsection
