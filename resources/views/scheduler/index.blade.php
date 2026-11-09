@extends('layouts.app')
@section('title', 'Report Scheduler')
@section('breadcrumbs')<x-crumb>Report Scheduler</x-crumb>@endsection
@section('content')
    <x-page-header title="Report Scheduler" subtitle="Automated report generation and email distribution (Africa/Nairobi time). Schedules run even when nobody is signed in.">
        <x-slot:actions>
            @can('scheduler.manage')<a href="{{ route('scheduler.create') }}" class="ksg-btn-primary">New schedule</a>@endcan
        </x-slot:actions>
    </x-page-header>

    <section class="ksg-card">
        @if ($schedules->isEmpty())
            <x-empty title="No schedules yet" />
        @else
            <div class="ksg-table-wrap">
                <table class="ksg-table">
                    <thead><tr><th>Name</th><th>Report</th><th>Period</th><th>Frequency</th><th>Formats</th><th>Last run</th><th>Next run</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                    @foreach ($schedules as $s)
                        <tr>
                            <td class="font-medium">{{ $s->name }}<span class="block text-xs font-normal text-neutral-500">{{ $s->individual_reports ? 'Individual campus' : '' }}{{ $s->individual_reports && $s->consolidated_report ? ' + ' : '' }}{{ $s->consolidated_report ? 'consolidated' : '' }}</span></td>
                            <td>{{ \App\Services\Reporting\ReportBuilder::TYPES[$s->report_type] ?? $s->report_type }}</td>
                            <td>{{ \App\Models\ReportSchedule::PERIODS[$s->period] ?? $s->period }}</td>
                            <td class="whitespace-nowrap">{{ \App\Models\ReportSchedule::FREQUENCIES[$s->frequency] }} at {{ $s->delivery_time }}</td>
                            <td>{{ collect($s->formats)->map(fn ($f) => strtoupper($f))->join(', ') }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ $s->last_run_at?->format('j M Y H:i') ?? '—' }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ $s->is_active ? $s->next_run_at?->format('j M Y H:i') : '—' }}</td>
                            <td><span @class(['ksg-badge', 'bg-ksg-green-50 text-ksg-green ring-ksg-green/30' => $s->is_active, 'bg-neutral-100 text-neutral-600 ring-neutral-300' => ! $s->is_active])>{{ $s->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td class="whitespace-nowrap text-right">
                                @can('scheduler.manage')
                                    <a href="{{ route('scheduler.edit', $s) }}" class="ksg-link text-xs">Edit</a>
                                    <form method="POST" action="{{ route('scheduler.run', $s) }}" class="ml-3 inline" data-confirm="Generate and send this report now?">
                                        @csrf<button class="ksg-link text-xs">Run now</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="mt-6 ksg-card" aria-labelledby="runs-heading">
        <h2 id="runs-heading" class="px-5 py-4 font-semibold">Recent runs</h2>
        @if ($recent->isEmpty())
            <x-empty title="No reports generated yet" class="border-t border-neutral-100" />
        @else
            <ul class="divide-y divide-neutral-100 border-t border-neutral-100">
                @foreach ($recent as $run)
                    <li class="flex flex-col gap-1 px-5 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                        <span><a href="{{ route('scheduler.batch', $run->batch) }}" class="ksg-link">{{ $run->schedule?->name ?? 'Manual run' }}</a>
                            · {{ \Illuminate\Support\Carbon::parse($run->period_from)->format('j M Y') }}{{ $run->period_from !== $run->period_to ? ' – '.\Illuminate\Support\Carbon::parse($run->period_to)->format('j M Y') : '' }}</span>
                        <span class="text-neutral-500">{{ $run->files }} file(s){{ $run->failures ? ' · '.$run->failures.' failed' : '' }} · {{ \Illuminate\Support\Carbon::parse($run->created_at)->format('j M Y H:i') }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
