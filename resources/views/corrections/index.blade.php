@extends('layouts.app')
@section('title', 'Correction Requests')
@section('breadcrumbs')<x-crumb>Corrections</x-crumb>@endsection
@section('content')
    <x-page-header title="Correction Requests" subtitle="Changes to locked records go through an approval before they are applied. Original values are always preserved." />
    @php
        $tabs = ['mine' => 'My requests'];
        if (auth()->user()->can('corrections.approve') || auth()->user()->can('submissions.view')) {
            $tabs = ['pending' => 'Pending approval', 'approved' => 'Awaiting amendment', 'decided' => 'Completed'] + $tabs;
        }
    @endphp
    <nav class="mb-4 flex flex-wrap gap-1" aria-label="Correction filters">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('corrections.index', ['tab' => $key]) }}" @class(['rounded-lg px-3 py-2 text-sm font-medium', 'bg-ksg-green text-white' => $tab === $key, 'bg-white text-neutral-700 ring-1 ring-neutral-200 hover:bg-neutral-50' => $tab !== $key])>{{ $label }}</a>
        @endforeach
    </nav>
    <section class="ksg-card">
        @if ($corrections->isEmpty())
            <x-empty title="No correction requests here" />
        @else
            <div class="ksg-table-wrap">
                <table class="ksg-table">
                    <thead><tr><th>Request</th><th>Record</th><th>Campus</th><th>Module</th><th>Reporting date</th><th>Requested by</th><th>Requested</th><th>Status</th></tr></thead>
                    <tbody>
                    @foreach ($corrections as $c)
                        <tr>
                            <td class="whitespace-nowrap"><a class="ksg-link" href="{{ route('corrections.show', $c) }}">{{ $c->reference }}</a></td>
                            <td class="whitespace-nowrap">{{ $c->record_reference }}</td>
                            <td class="whitespace-nowrap">{{ $c->campus->name }}</td>
                            <td>{{ $c->module->label() }}</td>
                            <td class="whitespace-nowrap">{{ $c->reporting_date->format('j M Y') }}</td>
                            <td class="whitespace-nowrap">{{ $c->requester->name }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ $c->requested_at->format('j M Y H:i') }}</td>
                            <td><span class="ksg-badge {{ $c->status->badge() }}">{{ $c->status->label() }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-neutral-100 px-5 py-3">{{ $corrections->links() }}</div>
        @endif
    </section>
@endsection
