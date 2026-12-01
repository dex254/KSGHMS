{{-- One operational module section of a report. --}}
@php
    $s = $report[$key];
    $money = $s['money'] ?? [];
    $fmt = fn ($metric, $value) => number_format((float) ($value ?? 0), in_array($metric, $money, true) ? 2 : ($metric === 'occupancy_rate' ? 1 : 0)).($metric === 'occupancy_rate' ? '%' : '');
@endphp
<section class="ksg-card" aria-labelledby="sec-{{ $key }}">
    <div class="flex flex-wrap items-baseline justify-between gap-2 px-5 py-4">
        <h2 id="sec-{{ $key }}" class="text-lg font-semibold">{{ $s['label'] }}</h2>
        <span class="text-xs text-neutral-500">{{ $s['count'] }} submitted record(s)</span>
    </div>
    <div class="grid grid-cols-2 gap-3 border-t border-neutral-100 px-5 py-4 md:grid-cols-3 xl:grid-cols-6">
        @foreach ($s['metrics'] as $metric => $label)
            <div class="rounded-xl bg-ksg-cream px-4 py-3">
                <p class="text-xs text-neutral-500">{{ $label }}</p>
                <p class="mt-1 text-lg font-bold tabular-nums">{{ is_numeric($s['totals'][$metric] ?? null) ? $fmt($metric, $s['totals'][$metric]) : '—' }}</p>
            </div>
        @endforeach
        @foreach ($s['averages'] as $label => $value)
            <div class="rounded-xl bg-ksg-lime-50 px-4 py-3"><p class="text-xs text-neutral-500">Average {{ str_replace('_', ' ', $label) }}</p><p class="mt-1 text-lg font-bold tabular-nums">{{ $value }}</p></div>
        @endforeach
    </div>
    @if (($s['unpriced'] ?? 0) > 0 && $money)
        <p class="mx-5 mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900" role="status">
            {{ $s['unpriced'] }} of {{ $s['count'] }} record(s) had no active campus prices, so they are not included in the KES amounts.
        </p>
    @endif
    @isset($charts[$key])
        <div class="px-5 pb-4"><x-chart :id="'rc-'.$key" :config="$charts[$key]" :title="'Trend by '.$report['period']->granularity()" height="h-60" class="shadow-none" /></div>
    @endisset

    @if (count($report['campuses']) > 1)
        <h3 class="border-t border-neutral-100 px-5 pb-2 pt-4 text-sm font-semibold">By campus</h3>
        <div class="ksg-table-wrap">
            <table class="ksg-table">
                <thead><tr><th>Campus</th><th class="text-right">Records</th>@foreach ($s['metrics'] as $label)<th class="text-right">{{ $label }}</th>@endforeach</tr></thead>
                <tbody>
                @foreach ($s['by_campus'] as $row)
                    <tr><td class="whitespace-nowrap">{{ $row['campus'] }}</td><td class="text-right tabular-nums">{{ $row['reports'] }}</td>
                        @foreach ($s['metrics'] as $metric => $label)<td class="text-right tabular-nums">{{ $fmt($metric, $row[$metric] ?? 0) }}</td>@endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h3 class="border-t border-neutral-100 px-5 pb-2 pt-4 text-sm font-semibold">Breakdown by {{ $report['period']->granularity() }}</h3>
    <div class="ksg-table-wrap max-h-96 overflow-y-auto">
        <table class="ksg-table">
            <thead class="sticky top-0"><tr><th>Period</th>@foreach ($s['metrics'] as $label)<th class="text-right">{{ $label }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach ($s['by_bucket'] as $row)
                <tr><td class="whitespace-nowrap">{{ $row['label'] }}</td>
                    @foreach ($s['metrics'] as $metric => $label)<td class="text-right tabular-nums">{{ $fmt($metric, $row[$metric] ?? 0) }}</td>@endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <details class="border-t border-neutral-100">
        <summary class="cursor-pointer px-5 py-3 text-sm font-semibold text-ksg-green">Detailed records ({{ count($s['rows']) }})</summary>
        <div class="ksg-table-wrap max-h-[32rem] overflow-y-auto">
            <table class="ksg-table">
                <thead class="sticky top-0"><tr>@foreach ($s['columns'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                <tbody>
                @forelse ($s['rows'] as $row)
                    <tr>
                        @foreach ($s['columns'] as $col => $label)
                            <td class="whitespace-nowrap {{ is_numeric($row[$col] ?? null) ? 'text-right tabular-nums' : '' }}">
                                @if ($col === 'reference')<a class="ksg-link" href="{{ $row['url'] }}">{{ $row[$col] }}</a>@elseif (in_array($col, $money, true) && $row[$col] !== null){{ number_format($row[$col], 2) }}@else{{ $row[$col] ?? '—' }}@endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($s['columns']) }}" class="text-center text-neutral-500">No submitted records in this period.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </details>
</section>
