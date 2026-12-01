@extends('layouts.app')
@section('title', 'Management Dashboard')
@section('content')
    <x-page-header :eyebrow="$resolved->roleCentre->name" title="Management Dashboard"
                   :subtitle="'Institution-wide operational overview · '.$period->label.' · '.$report['campus_label']">
        <x-slot:actions>
            @if ($resolved->canAny(['reports.consolidated']))
                <a href="{{ route('reports.show', request()->query() + ['type' => 'comprehensive']) }}" class="ksg-btn-secondary">Open full report</a>
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-period-filter :action="route('dashboard')" :period="$period" :campuses="$allCampuses" :selected-campuses="$selectedCampuses" class="mb-6" />

    <section aria-label="Summary" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-7">
        @foreach ($cards as $card)
            @php
                [$label, $value, $link] = $card;
                $href = match ($link) {
                    'catering' => route('catering.index', request()->query()),
                    'housekeeping' => route('housekeeping.index', request()->query()),
                    'hospitality' => route('hospitality.index', request()->query()),
                    'conference' => route('conferences.index', request()->query()),
                    'compliance' => $resolved->can('reports.consolidated') ? route('reports.compliance', request()->query()) : null,
                    'corrections' => route('corrections.index'),
                    default => null,
                };
            @endphp
            <x-stat :label="$label" :value="$value" :tone="$card[3] ?? null" :href="$href" />
        @endforeach
    </section>

    <section class="mt-6 grid gap-4 lg:grid-cols-2" aria-label="Campus comparison">
        <x-chart id="chart-compliance" :config="$charts['compliance']" title="Reporting compliance by campus" hint="Click a campus for details" />
        <x-chart id="chart-catering" :config="$charts['catering']" title="Participants fed by campus" />
        <x-chart id="chart-occupancy" :config="$charts['occupancy']" title="Housekeeping occupancy by campus" />
        <x-chart id="chart-rooms" :config="$charts['rooms']" title="Room utilisation by campus" />
        <x-chart id="chart-hospitality" :config="$charts['hospitality']" title="Hospitality services and guests" />
        <x-chart id="chart-conferences" :config="$charts['conferences']" title="Conferences and participants" />
        <x-chart id="chart-trend" :config="$charts['trend']" title="Operational trend" :hint="'By '.$period->granularity()" class="lg:col-span-2" />
    </section>

    <section class="mt-6 ksg-card" aria-labelledby="campus-table">
        <div class="flex items-center justify-between px-5 py-4">
            <h2 id="campus-table" class="font-semibold">Campus comparison</h2>
            <span class="text-xs text-neutral-500">{{ $period->label }}</span>
        </div>
        <div class="ksg-table-wrap">
            <table class="ksg-table">
                <thead><tr>
                    <th>Campus</th><th class="text-right">Compliance</th><th class="text-right">Missing</th><th class="text-right">Fed</th>
                    <th class="text-right">Occupied</th><th class="text-right">Participant rooms</th><th class="text-right">Staff rooms</th><th class="text-right">Occupancy</th>
                    <th class="text-right">Hospitality guests</th><th class="text-right">Conferences</th><th class="text-right">Participants</th>
                </tr></thead>
                <tbody>
                @foreach ($report['comparison'] as $row)
                    @php $c = $report['compliance']['by_campus'][$row['campus_id']] ?? null; @endphp
                    <tr>
                        <td><a class="ksg-link" href="{{ route('campuses.show', $row['campus_id']) }}">{{ $row['campus'] }}</a></td>
                        <td class="text-right"><x-compliance-dot :indicator="$c['indicator'] ?? 'grey'" :label="$row['compliance'] === null ? 'n/a' : $row['compliance'].'%'" /></td>
                        <td class="text-right tabular-nums">{{ $row['missing'] }}</td>
                        <td class="text-right tabular-nums">{{ number_format($row['participants_fed']) }}</td>
                        <td class="text-right tabular-nums">{{ number_format($row['rooms_occupied']) }}</td>
                        <td class="text-right tabular-nums">{{ number_format($row['participant_rooms']) }}</td>
                        <td class="text-right tabular-nums">{{ number_format($row['staff_rooms']) }}</td>
                        <td class="text-right tabular-nums">{{ $row['occupancy_rate'] }}%</td>
                        <td class="text-right tabular-nums">{{ number_format($row['hospitality_guests']) }}</td>
                        <td class="text-right tabular-nums">{{ $row['conferences'] }}</td>
                        <td class="text-right tabular-nums">{{ number_format($row['conference_participants']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection
