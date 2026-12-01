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
@php $logoPath = public_path(config('ksg.logo')); @endphp
@if (is_file($logoPath))
    <img src="data:image/png;base64,{{ base64_encode(file_get_contents($logoPath)) }}" alt="{{ config('ksg.institution') }} logo" style="height:42px;float:right;">
@endif
<h1>{{ config('ksg.institution') }}</h1>
<div style="font-size:12px;font-weight:bold">{{ $report['title'] }}</div>
<div class="meta">Amounts in Kenya Shillings (KES), projected from the campus prices that applied to each record. Reporting period: {{ $report['period']->label }} · Campuses: {{ $report['campus_label'] }} · Generated {{ $report['generated_at']->format('j M Y H:i') }} by {{ $report['generated_by'] }}</div>

<h2>Executive summary</h2>
@if ($report['compared_with'] ?? null)
    <div class="meta">Change compared with {{ $report['compared_with']->label }} in brackets.</div>
@endif
<table><tbody>
@foreach (array_chunk($report['summary'], 3) as $chunk)
    <tr>@foreach ($chunk as $line)<td>{{ $line[0] }}</td><td class="num"><strong>{{ is_numeric($line[1]) ? number_format($line[1]) : $line[1] }}</strong>@if (! empty($line[3])) <span style="color:#555">({{ $line[3] }})</span>@endif</td>@endforeach</tr>
@endforeach
</tbody></table>

@if (isset($report['financial']))
    @php $f = $report['financial']; $chunks = array_chunk($f['buckets'], 8, true); @endphp
    <h2>Financial summary ({{ strtolower($f['unit_label']) }})</h2>
    @foreach ($chunks as $i => $chunk)
        <table><thead><tr><th>Indicator</th>@foreach ($chunk as $label)<th class="num">{{ $label }}</th>@endforeach @if ($loop->last)<th class="num">TOTAL</th>@endif</tr></thead><tbody>
        @foreach ($f['rows'] as $key => $row)
            <tr @if (in_array($key, ['revenue_total', 'cost_total', 'net'], true)) style="font-weight:bold" @endif><td>{{ $row['label'] }}{{ $row['money'] ? ' (KES)' : '' }}</td>
                @foreach ($chunk as $bucket => $label)<td class="num">{{ number_format($row['values'][$bucket] ?? 0) }}</td>@endforeach
                @if ($loop->parent->last)<td class="num">{{ number_format($row['total']) }}</td>@endif
            </tr>
        @endforeach
        </tbody></table>
    @endforeach
    @if ($f['unpriced'] > 0)<p class="grey">{{ $f['unpriced'] }} record(s) had no active campus prices and add volumes only.</p>@endif
@endif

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
    <table><thead><tr><th>Campus</th><th class="num">Compliance</th><th class="num">Fed</th><th class="num">Occupied</th><th class="num">Particip. rooms</th><th class="num">Staff rooms</th><th class="num">Occupancy</th><th class="num">Hosp. guests</th><th class="num">Conferences</th><th class="num">Participants</th><th class="num">Catering cost</th><th class="num">Accom. revenue</th><th class="num">Hosp. cost</th><th class="num">Conf. revenue</th></tr></thead><tbody>
    @foreach ($report['comparison'] as $r)
        <tr><td>{{ $r['campus'] }}</td><td class="num">{{ $r['compliance'] === null ? 'n/a' : $r['compliance'].'%' }}</td><td class="num">{{ number_format($r['participants_fed']) }}</td><td class="num">{{ number_format($r['rooms_occupied']) }}</td><td class="num">{{ number_format($r['participant_rooms']) }}</td><td class="num">{{ number_format($r['staff_rooms']) }}</td><td class="num">{{ $r['occupancy_rate'] }}%</td><td class="num">{{ number_format($r['hospitality_guests']) }}</td><td class="num">{{ $r['conferences'] }}</td><td class="num">{{ number_format($r['conference_participants']) }}</td>@foreach (['catering_cost', 'accommodation_revenue', 'hospitality_cost', 'conference_revenue'] as $amount)<td class="num">{{ number_format($r[$amount]) }}</td>@endforeach</tr>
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
