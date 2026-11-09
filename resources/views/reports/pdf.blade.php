<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>{{ $report['title'] }}</title>
<style>
    @page { margin: 22px 26px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #111a14; }
    h1 { font-size: 15px; color: #1b5e3b; margin: 0 0 2px; }
    h2 { font-size: 12px; color: #1b5e3b; border-bottom: 2px solid #c5e000; padding-bottom: 3px; margin: 16px 0 6px; }
    h3 { font-size: 10px; margin: 10px 0 4px; }
    .meta { color: #555; margin-bottom: 8px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
    th { background: #1b5e3b; color: #fff; text-align: left; padding: 4px 5px; font-weight: bold; }
    td { padding: 3px 5px; border-bottom: 1px solid #e5e5e5; }
    tr:nth-child(even) td { background: #fbf8f2; }
    .num { text-align: right; }
    .stripe { height: 4px; background: #1b5e3b; margin-bottom: 8px; }
    .green { color: #047857; } .amber { color: #b45309; } .red { color: #b91c1c; } .grey { color: #888; }
    .page-break { page-break-before: always; }
</style></head>
<body>
<div class="stripe"></div>
<h1>{{ config('ksg.institution') }}</h1>
<div style="font-size:12px;font-weight:bold">{{ $report['title'] }}</div>
<div class="meta">Reporting period: {{ $report['period']->label }} · Campuses: {{ $report['campus_label'] }} · Generated {{ $report['generated_at']->format('j M Y H:i') }} by {{ $report['generated_by'] }}</div>

<h2>Executive summary</h2>
<table><tbody>
@foreach (array_chunk($report['summary'], 3) as $chunk)
    <tr>@foreach ($chunk as [$label, $value])<td>{{ $label }}</td><td class="num"><strong>{{ is_numeric($value) ? number_format($value) : $value }}</strong></td>@endforeach</tr>
@endforeach
</tbody></table>

@foreach (['catering', 'housekeeping', 'hospitality', 'conference'] as $key)
    @continue(! in_array($key, $report['sections'], true))
    @php $s = $report[$key]; @endphp
    <h2>{{ $s['label'] }}</h2>
    <table><thead><tr>@foreach ($s['metrics'] as $label)<th class="num">{{ $label }}</th>@endforeach</tr></thead>
        <tbody><tr>@foreach ($s['metrics'] as $m => $l)<td class="num">{{ number_format($s['totals'][$m] ?? 0, $m === 'occupancy_rate' ? 1 : 0) }}</td>@endforeach</tr></tbody></table>
    @if (count($report['campuses']) > 1)
        <h3>By campus</h3>
        <table><thead><tr><th>Campus</th>@foreach ($s['metrics'] as $label)<th class="num">{{ $label }}</th>@endforeach</tr></thead><tbody>
        @foreach ($s['by_campus'] as $row)<tr><td>{{ $row['campus'] }}</td>@foreach ($s['metrics'] as $m => $l)<td class="num">{{ number_format($row[$m] ?? 0, $m === 'occupancy_rate' ? 1 : 0) }}</td>@endforeach</tr>@endforeach
        </tbody></table>
    @endif
    <h3>Breakdown by {{ $report['period']->granularity() }}</h3>
    <table><thead><tr><th>Period</th>@foreach ($s['metrics'] as $label)<th class="num">{{ $label }}</th>@endforeach</tr></thead><tbody>
    @foreach ($s['by_bucket'] as $row)
        @continue(collect($s['metrics'])->keys()->every(fn ($m) => empty($row[$m])))
        <tr><td>{{ $row['label'] }}</td>@foreach ($s['metrics'] as $m => $l)<td class="num">{{ number_format($row[$m] ?? 0, $m === 'occupancy_rate' ? 1 : 0) }}</td>@endforeach</tr>
    @endforeach
    </tbody></table>
@endforeach

@if (isset($report['comparison']))
    <h2 class="page-break">Campus comparison</h2>
    <table><thead><tr><th>Campus</th><th class="num">Compliance</th><th class="num">Fed</th><th class="num">Occupied</th><th class="num">Slept in</th><th class="num">Occupancy</th><th class="num">Hosp. guests</th><th class="num">Conferences</th><th class="num">Participants</th></tr></thead><tbody>
    @foreach ($report['comparison'] as $r)
        <tr><td>{{ $r['campus'] }}</td><td class="num">{{ $r['compliance'] === null ? 'n/a' : $r['compliance'].'%' }}</td><td class="num">{{ number_format($r['participants_fed']) }}</td><td class="num">{{ number_format($r['rooms_occupied']) }}</td><td class="num">{{ number_format($r['rooms_slept_in']) }}</td><td class="num">{{ $r['occupancy_rate'] }}%</td><td class="num">{{ number_format($r['hospitality_guests']) }}</td><td class="num">{{ $r['conferences'] }}</td><td class="num">{{ number_format($r['conference_participants']) }}</td></tr>
    @endforeach
    </tbody></table>
@endif

@if (isset($report['compliance']) && in_array('compliance', $report['sections'], true))
    @php $c = $report['compliance']; @endphp
    <h2>Reporting compliance</h2>
    <p>Overall: <strong class="{{ $c['overall']['indicator'] }}">{{ $c['overall']['percentage'] === null ? 'n/a' : $c['overall']['percentage'].'%' }}</strong> · {{ $c['overall']['complete'] }} of {{ $c['overall']['required'] }} required submissions · {{ $c['overall']['late'] }} late · {{ $c['overall']['missing'] }} missing</p>
    <table><thead><tr><th>Campus</th>@foreach ($c['modules'] as $m)<th class="num">{{ $m->label() }}</th>@endforeach<th class="num">Overall</th></tr></thead><tbody>
    @foreach ($report['campuses'] as $campus)
        <tr><td>{{ $campus->name }}</td>
            @foreach ($c['modules'] as $m)@php $s = $c['by_campus_module'][$campus->id][$m->value] ?? null; @endphp
                <td class="num {{ $s['indicator'] ?? 'grey' }}">{{ ! $s || $s['required'] === 0 ? '—' : $s['percentage'].'% ('.$s['complete'].'/'.$s['required'].')' }}</td>
            @endforeach
            <td class="num {{ $c['by_campus'][$campus->id]['indicator'] ?? 'grey' }}">{{ ($c['by_campus'][$campus->id]['percentage'] ?? null) === null ? 'n/a' : $c['by_campus'][$campus->id]['percentage'].'%' }}</td>
        </tr>
    @endforeach
    </tbody></table>
@endif
</body></html>
