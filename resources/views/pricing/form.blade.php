@extends('layouts.app')
@php
    $isNew = ! $configuration->exists;
    $campus = $campuses->firstWhere('id', $configuration->campus_id) ?? $configuration->campus;
    $module = $configuration->module;
@endphp
@section('title', $isNew ? 'Configure prices' : 'Edit '.$configuration->reference)
@section('breadcrumbs')
    <x-crumb :href="route('pricing.index')">Pricing Settings</x-crumb>
    @if ($campus)<x-crumb :href="route('pricing.campus', $campus)">{{ $campus->name }}</x-crumb>@endif
    <x-crumb>{{ $isNew ? 'Configure' : $configuration->reference }}</x-crumb>
@endsection
@section('content')
    <x-page-header :title="$module->label().' prices'.($campus ? ' – '.$campus->name : '')" :eyebrow="$isNew ? 'New price list' : $configuration->reference"
                   subtitle="Prices apply automatically to the campus's records from the effective start date once approved and activated. Prices never apply retroactively." />

    @if ($isNew)
        <form method="GET" action="{{ route('pricing.create') }}" class="ksg-card mb-6 flex flex-wrap items-end gap-3 p-4">
            <div class="w-full sm:w-64">
                <label class="ksg-label text-xs" for="sel_campus">Campus</label>
                <select id="sel_campus" name="campus_id" class="ksg-input mt-1 py-2">
                    @foreach ($campuses as $c)<option value="{{ $c->id }}" @selected($c->id === $configuration->campus_id)>{{ $c->name }}</option>@endforeach
                </select>
            </div>
            <div class="w-full sm:w-52">
                <label class="ksg-label text-xs" for="sel_module">Operational module</label>
                <select id="sel_module" name="module" class="ksg-input mt-1 py-2">
                    @foreach (\App\Enums\OperationalModule::options() as $value => $label)<option value="{{ $value }}" @selected($value === $module->value)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <button class="ksg-btn-secondary">Select</button>
        </form>
    @endif

    @if ($configuration->status === \App\Enums\PricingStatus::Rejected && $configuration->rejection_reason)
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <strong>Returned for correction</strong> by {{ $configuration->rejecter?->name }}: {{ $configuration->rejection_reason }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <p class="font-semibold">Please correct the highlighted fields.</p>
            <ul class="mt-1 list-inside list-disc">@foreach (collect($errors->messages())->take(6) as $messages)<li>{{ $messages[0] }}</li>@endforeach</ul>
        </div>
    @endif

    @if (! $campus)
        <x-empty title="No campus available" message="You are not assigned to an active campus." class="ksg-card" />
    @else
        <form method="POST" action="{{ $isNew ? route('pricing.store') : route('pricing.update', $configuration) }}" novalidate class="space-y-5 pb-28">
            @csrf
            @if ($isNew)
                <input type="hidden" name="campus_id" value="{{ $campus->id }}">
                <input type="hidden" name="module" value="{{ $module->value }}">
            @else
                @method('PUT')
            @endif

            <x-form-section title="Effective period" letter="A" description="The start date must be today or later. Leave the end date blank to keep the prices until they are replaced.">
                <div class="grid gap-5 sm:grid-cols-3">
                    <x-field type="date" name="effective_from" label="Effective start date" required :value="$configuration->effective_from" :min="today()->toDateString()" />
                    <x-field type="date" name="effective_to" label="Effective end date" :value="$configuration->effective_to" />
                    <x-field type="textarea" name="notes" label="Notes for the approver" :value="$configuration->notes" rows="2" />
                </div>
            </x-form-section>

            <x-form-section title="Unit prices (KES)" letter="B"
                            :description="$fromSheet
                                ? 'Pre-filled with the charge sheet rates ('.\App\Services\Pricing\ChargeSheet::REFERENCE.'). Prices the charge sheet does not set are kept from the prices in effect. Review every price before submitting.'
                                : ($isNew && $source ? 'Pre-filled from the prices currently in effect ('.$source->reference.'). Change only what is new.' : 'Prices marked * are required to submit. Blank category prices use the default rate.')">
                @if (! $fromSheet && $isNew && in_array($campus->code, \App\Services\Pricing\ChargeSheet::CAMPUSES, true))
                    <p class="mb-3 text-sm"><a href="{{ route('pricing.create', ['campus_id' => $campus->id, 'module' => $module->value, 'source' => 'charge-sheet']) }}" class="ksg-link">Fill in the charge sheet rates instead</a></p>
                @endif
                <div class="ksg-table-wrap rounded-xl border border-neutral-200">
                    <table class="ksg-table">
                        <thead><tr><th>Pricing category</th><th>Unit</th>@if ($isNew && $source)<th class="text-right">Current price</th>@endif<th>New unit price</th></tr></thead>
                        <tbody>
                        @foreach ($items as $item)
                            @php
                                $dot = 'prices.'.$item['key'];
                                $existing = $sourceItems->get($item['key']);
                                $currentItem = $currentItems->get($item['key']);
                                $err = $errors->first($dot.'.unit_price');
                                $id = 'p_'.str_replace(':', '_', $item['key']);
                            @endphp
                            <tr>
                                <td>
                                    <label for="{{ $id }}" class="font-medium">{{ $item['label'] }} @if ($item['required'])<span class="text-red-600" aria-hidden="true">*</span>@endif</label>
                                    @if ($item['rule'])<span class="block text-xs text-neutral-500">{{ $item['rule'] }}</span>@endif
                                </td>
                                <td>
                                    @if (count($item['unit_options']) > 1)
                                        <label class="sr-only" for="{{ $id }}_unit">Unit for {{ $item['label'] }}</label>
                                        <select id="{{ $id }}_unit" name="prices[{{ $item['key'] }}][unit]" class="ksg-input w-44 py-2">
                                            @foreach ($item['unit_options'] as $unit)
                                                <option value="{{ $unit }}" @selected(old($dot.'.unit', $existing?->unit ?? $item['unit']) === $unit)>{{ \App\Services\Pricing\PriceCatalogue::unitLabel($unit) }}</option>
                                            @endforeach
                                        </select>
                                    @else
                                        <span class="text-sm text-neutral-600">{{ \App\Services\Pricing\PriceCatalogue::unitLabel($item['unit']) }}</span>
                                    @endif
                                </td>
                                @if ($isNew && $source)
                                    <td class="text-right tabular-nums text-neutral-500">{{ $currentItem ? number_format((float) $currentItem->unit_price, 2) : '—' }}</td>
                                @endif
                                <td>
                                    <input id="{{ $id }}" type="number" min="0" step="0.01" inputmode="decimal" name="prices[{{ $item['key'] }}][unit_price]"
                                           value="{{ old($dot.'.unit_price', $existing ? number_format((float) $existing->unit_price, 2, '.', '') : null) }}"
                                           class="ksg-input w-40 py-2 text-right" @if ($err) aria-invalid="true" @endif>
                                    @if ($err)<p class="mt-1 text-xs text-red-700">{{ $err }}</p>@endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-form-section>

            <div class="fixed inset-x-0 bottom-0 z-30 border-t border-neutral-200 bg-white/95 backdrop-blur">
                <div class="mx-auto flex max-w-[90rem] flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <p class="hidden text-xs text-neutral-500 sm:block">{{ $campus->name }} · {{ $module->label() }} · configured by {{ $configuration->configurer?->name ?? auth()->user()->name }}</p>
                    <div class="flex gap-2">
                        <a href="{{ $isNew ? route('pricing.campus', $campus) : $configuration->url() }}" class="ksg-btn-secondary flex-1 sm:flex-none">Cancel</a>
                        <button type="submit" name="intent" value="draft" class="ksg-btn-secondary flex-1 sm:flex-none">Save pricing</button>
                        <button type="submit" name="intent" value="submit" class="ksg-btn-primary flex-1 sm:flex-none">Submit for approval</button>
                    </div>
                </div>
            </div>
        </form>
    @endif
@endsection
