@extends('layouts.app')
@section('title', 'Generated reports')
@section('breadcrumbs')
    @if (auth()->user()->can('scheduler.view') || auth()->user()->can('scheduler.manage'))<x-crumb :href="route('scheduler.index')">Report Scheduler</x-crumb>@endif
    <x-crumb>Generated reports</x-crumb>
@endsection
@section('content')
    @php $first = $reports->first(); @endphp
    <x-page-header :title="$first->schedule?->name ?? 'Generated reports'"
                   :subtitle="'Period '.$first->period_from->format('j M Y').($first->period_from->eq($first->period_to) ? '' : ' – '.$first->period_to->format('j M Y')).' · generated '.$first->created_at->format('j M Y H:i')" />
    <section class="ksg-card">
        <h2 class="px-5 py-4 font-semibold">Files</h2>
        <div class="ksg-table-wrap border-t border-neutral-100">
            <table class="ksg-table">
                <thead><tr><th>Report</th><th>Scope</th><th>Campuses</th><th>Format</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @foreach ($reports as $r)
                    <tr>
                        <td>{{ $r->title }}</td><td>{{ ucfirst($r->scope) }}</td>
                        <td>{{ collect($r->campus_ids)->map(fn ($id) => $campusNames[$id] ?? $id)->join(', ') }}</td>
                        <td>{{ strtoupper($r->format) }}</td>
                        <td>@if ($r->status === 'generated')<span class="ksg-badge bg-ksg-green-50 text-ksg-green ring-ksg-green/30">Generated</span>@else<span class="ksg-badge bg-red-50 text-red-700 ring-red-300" title="{{ $r->error }}">Failed</span>@endif</td>
                        <td class="text-right">@if ($r->path)<a href="{{ route('scheduler.download', $r) }}" class="ksg-link text-xs">Download</a>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
    <section class="mt-6 ksg-card">
        <h2 class="px-5 py-4 font-semibold">Delivery status</h2>
        <div class="ksg-table-wrap border-t border-neutral-100">
            <table class="ksg-table">
                <thead><tr><th>Recipient</th><th>Email</th><th>Status</th><th>Attempts</th><th>Delivered</th><th>Last error</th></tr></thead>
                <tbody>
                @forelse ($deliveries as $d)
                    <tr>
                        <td>{{ $d->recipient?->name ?? '—' }}</td><td>{{ $d->recipient_email }}</td>
                        <td><span @class(['ksg-badge', 'bg-ksg-green-50 text-ksg-green ring-ksg-green/30' => $d->status === 'sent', 'bg-amber-50 text-amber-800 ring-amber-300' => $d->status === 'pending', 'bg-red-50 text-red-700 ring-red-300' => $d->status === 'failed'])>{{ ucfirst($d->status) }}</span></td>
                        <td>{{ $d->attempts }}</td><td class="whitespace-nowrap">{{ $d->sent_at?->format('j M Y H:i') ?? '—' }}</td>
                        <td class="max-w-sm truncate text-xs text-neutral-500" title="{{ $d->last_error }}">{{ $d->last_error ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-neutral-500">No recipients.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
