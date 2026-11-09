@extends('layouts.app')
@section('title', $correction->reference)
@section('breadcrumbs')
    <x-crumb :href="route('corrections.index')">Corrections</x-crumb>
    <x-crumb>{{ $correction->reference }}</x-crumb>
@endsection
@section('content')
    <x-page-header :title="'Correction '.$correction->reference" :eyebrow="$correction->module->label().' · '.$correction->campus->name">
        <x-slot:actions><span class="ksg-badge {{ $correction->status->badge() }}">{{ $correction->status->label() }}</span></x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-form-section title="Requested changes">
                <div class="ksg-table-wrap">
                    <table class="ksg-table">
                        <thead><tr><th>Field</th><th>Original value</th><th>Proposed value</th>@if ($correction->amendment)<th>Applied value</th>@endif</tr></thead>
                        <tbody>
                        @foreach ($correction->proposed_values as $field => $value)
                            <tr>
                                <td class="font-medium">{{ $fields[$field] ?? $field }}</td>
                                <td class="text-neutral-500">{{ $correction->original_values[$field] ?? '—' }}</td>
                                <td class="font-medium text-ksg-green">{{ $value }}</td>
                                @if ($correction->amendment)<td class="font-medium">{{ $correction->amendment->amended_values[$field] ?? '—' }}</td>@endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <x-dl class="mt-5" cols="sm:grid-cols-2" :items="['Reason for correction' => $correction->reason, 'Supporting explanation' => $correction->explanation]" />
            </x-form-section>

            @can('decide', $correction)
                <section class="ksg-card p-5" aria-labelledby="decision-heading">
                    <h2 id="decision-heading" class="font-semibold">Decision</h2>
                    <p class="mt-1 text-sm text-neutral-500">Approving allows a controlled amendment; the original values remain on record. Rejecting keeps the record locked as it is.</p>
                    <div class="mt-4 grid gap-4 md:grid-cols-2">
                        <form method="POST" action="{{ route('corrections.approve', $correction) }}" class="rounded-xl border border-neutral-200 p-4" data-confirm="Approve this correction request?">
                            @csrf
                            <label for="approve_notes" class="ksg-label">Approval explanation (optional)</label>
                            <textarea id="approve_notes" name="decision_notes" rows="3" class="ksg-input mt-1.5"></textarea>
                            <button class="ksg-btn-primary mt-3">Approve correction</button>
                        </form>
                        <form method="POST" action="{{ route('corrections.reject', $correction) }}" class="rounded-xl border border-red-100 bg-red-50/40 p-4">
                            @csrf
                            <label for="reject_notes" class="ksg-label">Rejection reason <span class="text-red-600">*</span></label>
                            <textarea id="reject_notes" name="decision_notes" rows="3" class="ksg-input mt-1.5" @error('decision_notes') aria-invalid="true" @enderror>{{ old('decision_notes') }}</textarea>
                            @error('decision_notes')<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
                            <button class="ksg-btn-danger mt-3">Reject correction</button>
                        </form>
                    </div>
                </section>
            @endcan

            @can('apply', $correction)
                <div class="ksg-card flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm">This correction is approved. Apply the amendment to update the record.</p>
                    <a href="{{ route('corrections.amend', $correction) }}" class="ksg-btn-primary">Apply amendment</a>
                </div>
            @endcan
        </div>

        <aside class="ksg-card p-5">
            <h2 class="font-semibold">Request details</h2>
            <x-dl class="mt-4" cols="grid-cols-1" :items="[
                'Original record' => $correction->record_reference,
                'Campus' => $correction->campus->name,
                'Reporting date' => $correction->reporting_date->format('j M Y'),
                'Requested by' => $correction->requester->name.' · '.$correction->requested_at->format('j M Y H:i'),
                'Decided by' => $correction->decider ? $correction->decider->name.' · '.$correction->decided_at->format('j M Y H:i') : null,
                'Decision explanation' => $correction->decision_notes,
                'Amended by' => $correction->amendment ? $correction->amendment->amender->name.' · '.$correction->amendment->amended_at->format('j M Y H:i') : null,
            ]" />
            <a href="{{ $correction->record->url() }}" class="ksg-btn-secondary mt-5 w-full">View original record</a>
        </aside>
    </div>
@endsection
