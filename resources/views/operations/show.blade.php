@extends('layouts.app')
@php $prefix = $module->routePrefix(); @endphp
@section('title', $record->reference)
@section('breadcrumbs')
    <x-crumb :href="route($prefix.'.index')">{{ $module->label() }}</x-crumb>
    <x-crumb>{{ $record->reference }}</x-crumb>
@endsection
@section('content')
    <x-page-header :eyebrow="$module->label().' · '.$record->campus->name" :title="$record->displayTitle()">
        <x-slot:actions>
            <x-status-badge :status="$record->status" :locked="$record->isLocked()" :late="$record->is_late" />
        </x-slot:actions>
    </x-page-header>

    @if ($record->status === \App\Enums\RecordStatus::Rejected)
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <strong>Returned for correction</strong> by {{ $record->rejecter?->name }} on {{ $record->rejected_at?->format('j M Y H:i') }}: {{ $record->rejection_reason }}
        </div>
    @endif
    @if ($record->isLocked() && $record->status !== \App\Enums\RecordStatus::CorrectionRequested)
        <div class="mb-6 rounded-xl border border-ksg-brown/20 bg-ksg-brown-50 px-4 py-3 text-sm text-ksg-brown">
            This record was locked on {{ $record->locked_at->format('j M Y H:i') }} after the reporting deadline. Changes require an approved correction request.
        </div>
    @endif

    {{-- Actions --}}
    <div class="mb-6 flex flex-wrap gap-2">
        @can('update', $record)
            <a href="{{ route($prefix.'.edit', $record) }}" class="ksg-btn-primary">{{ $record->isDraft() ? 'Continue editing' : 'Edit record' }}</a>
        @endcan
        @can('requestCorrection', $record)
            <a href="{{ route('corrections.create', [$module->value, $record->id]) }}" class="ksg-btn-accent">Request correction</a>
        @endcan
        @if ($correction = $record->corrections->firstWhere('status', \App\Enums\CorrectionStatus::Approved))
            @can('apply', $correction)
                <a href="{{ route('corrections.amend', $correction) }}" class="ksg-btn-primary">Apply approved amendment</a>
            @endcan
        @endif
        @can('delete', $record)
            <form method="POST" action="{{ route($prefix.'.destroy', $record) }}" data-confirm="Discard this draft? This cannot be undone.">
                @csrf @method('DELETE')
                <button class="ksg-btn-danger">Discard draft</button>
            </form>
        @endcan
        <a href="{{ route($prefix.'.index') }}" class="ksg-btn-secondary">Back to {{ strtolower($module->label()) }}</a>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            @include('operations.'.$module->value.'._details')
            @include('operations._pricing-details')

            @canany(['review', 'approve'], $record)
                <section class="ksg-card p-5" aria-labelledby="review-heading">
                    <h2 id="review-heading" class="font-semibold">Management review</h2>
                    <p class="mt-1 text-sm text-neutral-500">
                        {{ $approvalRequired ? 'Approval is required for '.strtolower($module->label()).' records.' : 'Approval is optional for this module; you may still review, approve or return the record.' }}
                    </p>
                    <div class="mt-4 grid gap-4 md:grid-cols-2">
                        @can('review', $record)
                            <form method="POST" action="{{ route($prefix.'.review', $record) }}" class="rounded-xl border border-neutral-200 p-4">
                                @csrf
                                <label for="review_note" class="ksg-label">Review note (optional)</label>
                                <textarea id="review_note" name="note" rows="2" class="ksg-input mt-1.5"></textarea>
                                <button class="ksg-btn-secondary mt-3">Mark as reviewed</button>
                            </form>
                        @endcan
                        @can('approve', $record)
                            <form method="POST" action="{{ route($prefix.'.approve', $record) }}" class="rounded-xl border border-neutral-200 p-4" data-confirm="Approve this record?">
                                @csrf
                                <label for="approve_note" class="ksg-label">Approval note (optional)</label>
                                <textarea id="approve_note" name="note" rows="2" class="ksg-input mt-1.5"></textarea>
                                <button class="ksg-btn-primary mt-3">Approve</button>
                            </form>
                            <form method="POST" action="{{ route($prefix.'.reject', $record) }}" class="rounded-xl border border-red-100 bg-red-50/40 p-4 md:col-span-2">
                                @csrf
                                <label for="reject_reason" class="ksg-label">Return to campus — reason</label>
                                <textarea id="reject_reason" name="reason" rows="2" class="ksg-input mt-1.5" @error('reason') aria-invalid="true" @enderror>{{ old('reason') }}</textarea>
                                @error('reason')<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
                                <button class="ksg-btn-danger mt-3">Reject and return</button>
                            </form>
                        @endcan
                    </div>
                </section>
            @endcanany

            @if ($record->corrections->isNotEmpty())
                <section class="ksg-card" aria-labelledby="corrections-heading">
                    <h2 id="corrections-heading" class="px-5 py-4 font-semibold">Correction requests</h2>
                    <ul class="divide-y divide-neutral-100 border-t border-neutral-100">
                        @foreach ($record->corrections as $c)
                            <li class="flex flex-col gap-1 px-5 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                                <span><a href="{{ route('corrections.show', $c) }}" class="ksg-link">{{ $c->reference }}</a> · {{ $c->requester->name }} · {{ $c->requested_at->format('j M Y H:i') }}</span>
                                <span class="ksg-badge {{ $c->status->badge() }}">{{ $c->status->label() }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($record->amendments->isNotEmpty())
                <section class="ksg-card" aria-labelledby="amend-heading">
                    <h2 id="amend-heading" class="px-5 py-4 font-semibold">Amendment history <span class="text-sm font-normal text-neutral-500">· original values preserved</span></h2>
                    @foreach ($record->amendments as $amendment)
                        <div class="border-t border-neutral-100 px-5 py-4">
                            <p class="text-sm text-neutral-600">Amended by <strong>{{ $amendment->amender->name }}</strong> on {{ $amendment->amended_at->format('j M Y H:i') }} · approved by <strong>{{ $amendment->approver->name }}</strong> on {{ $amendment->approved_at->format('j M Y H:i') }}</p>
                            <div class="ksg-table-wrap mt-2">
                                <table class="ksg-table">
                                    <thead><tr><th>Field</th><th>Original value</th><th>Amended value</th></tr></thead>
                                    <tbody>
                                    @foreach ($amendment->amended_values as $field => $value)
                                        <tr><td>{{ $record::correctableFields()[$field] ?? $field }}</td><td class="text-neutral-500">{{ $amendment->original_values[$field] ?? '—' }}</td><td class="font-medium">{{ $value ?? '—' }}</td></tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endforeach
                </section>
            @endif
        </div>

        <aside class="space-y-6">
            @include('partials.record-ownership', ['record' => $record])
        </aside>
    </div>

    <section class="mt-6 ksg-card" aria-labelledby="history-heading">
        <h2 id="history-heading" class="px-5 py-4 font-semibold">Activity history</h2>
        @include('partials.activity-table', ['entries' => $record->activity])
    </section>
@endsection
