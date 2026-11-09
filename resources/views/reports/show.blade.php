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

    <section class="ksg-card mb-6 p-5" aria-label="Summary of key indicators">
        <h2 class="font-semibold">Summary of key indicators</h2>
        <dl class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            @foreach ($report['summary'] as [$label, $value])
                <div class="rounded-xl bg-ksg-cream px-4 py-3"><dt class="text-xs text-neutral-500">{{ $label }}</dt><dd class="mt-1 text-lg font-bold tabular-nums">{{ is_numeric($value) ? number_format($value) : $value }}</dd></div>
            @endforeach
        </dl>
    </section>

    <div class="space-y-6">
        @foreach (['catering', 'housekeeping', 'hospitality', 'conference'] as $key)
            @if (in_array($key, $report['sections'], true))
                @include('reports._module', ['key' => $key])
            @endif
        @endforeach
        @if (in_array('comparison', $report['sections'], true)) @include('reports._comparison') @endif
        @if (in_array('compliance', $report['sections'], true)) @include('reports._compliance') @endif
    </div>
@endsection
