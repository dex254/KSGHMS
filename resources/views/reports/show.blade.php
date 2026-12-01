@extends('layouts.app')
@section('title', $report['title'])
@section('breadcrumbs')
    <x-crumb :href="route('reports.index')">Reports</x-crumb>
    <x-crumb>{{ \App\Services\Reporting\ReportBuilder::TYPES[$report['type']] }}</x-crumb>
@endsection
@section('content')
    <x-page-header :title="$report['title']" :eyebrow="config('ksg.institution')"
                   :subtitle="$report['period']->label.' · '.$report['campus_label'].' · generated '.$report['generated_at']->format('j M Y H:i').' by '.$report['generated_by']">
        <x-slot:actions>
            @if ($canExport)
                <a href="{{ route('reports.export', ['format' => 'xlsx'] + $query) }}" class="ksg-btn-primary">Excel</a>
                <a href="{{ route('reports.export', ['format' => 'pdf'] + $query) }}" class="ksg-btn-secondary">PDF</a>
                <a href="{{ route('reports.export', ['format' => 'csv'] + $query) }}" class="ksg-btn-secondary">CSV</a>
            @endif
            <a href="{{ route('reports.index') }}" class="ksg-btn-secondary">New report</a>
        </x-slot:actions>
    </x-page-header>

    @if (in_array($report['type'], ['comparison', 'compliance'], true))
        <x-period-filter :action="route($report['type'] === 'comparison' ? 'reports.comparison' : 'reports.compliance')" :period="$report['period']"
                         :campuses="\App\Models\Campus::orderBy('name')->get()->filter(fn ($c) => app(\App\Services\Auth\ResolvedRoleCentre::class)->canAccessCampus($c->id))"
                         :selected-campuses="request('campus_ids', [])" class="mb-6" />
    @endif

    <nav class="mb-6 flex flex-wrap items-center justify-between gap-3" aria-label="Report period">
        <a href="{{ $navigation['previous']['url'] }}" class="ksg-btn-secondary" rel="prev">&larr; {{ $navigation['previous']['label'] }}</a>
        @if ($navigation['next'])
            <a href="{{ $navigation['next']['url'] }}" class="ksg-btn-secondary" rel="next">{{ $navigation['next']['label'] }} &rarr;</a>
        @endif
    </nav>

    <section class="ksg-card mb-6 p-5" aria-label="Summary of key indicators">
        <h2 class="font-semibold">Summary of key indicators</h2>
        @if ($report['compared_with'])
            <p class="mt-1 text-xs text-neutral-500">Change compared with {{ $report['compared_with']->label }}.</p>
        @endif
        <dl class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            @foreach ($report['summary'] as $line)
                @php [$label, $value] = $line; $before = $line[2] ?? null; $change = $line[3] ?? null; @endphp
                <div class="rounded-xl bg-ksg-cream px-4 py-3">
                    <dt class="text-xs text-neutral-500">{{ $label }}</dt>
                    <dd class="mt-1 text-lg font-bold tabular-nums">{{ is_numeric($value) ? number_format($value) : $value }}</dd>
                    @if ($report['compared_with'] && $before !== null)
                        <dd class="mt-1 text-xs tabular-nums text-neutral-600" title="{{ $report['compared_with']->label }}">
                            @if ($change && $change !== 'No change' && $change !== 'New')
                                <span class="font-semibold">{{ str_starts_with($change, '-') ? '▼' : '▲' }} {{ ltrim($change, '+-') }}</span>
                            @else
                                <span class="font-semibold">{{ $change }}</span>
                            @endif
                            · was {{ is_numeric($before) ? number_format($before) : $before }}
                        </dd>
                    @endif
                </div>
            @endforeach
        </dl>
    </section>

    <div class="space-y-6">
        @if (in_array('financial', $report['sections'], true)) @include('reports._financial') @endif
        @foreach (['catering', 'housekeeping', 'hospitality', 'conference'] as $key)
            @if (in_array($key, $report['sections'], true))
                @include('reports._module', ['key' => $key])
            @endif
        @endforeach
        @if (in_array('comparison', $report['sections'], true)) @include('reports._comparison') @endif
        @if (in_array('compliance', $report['sections'], true)) @include('reports._compliance') @endif
    </div>
@endsection
