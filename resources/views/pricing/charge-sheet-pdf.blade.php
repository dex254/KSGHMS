<!DOCTYPE html>
@php
    $config = config('ksg.charge_sheet');
    $units = \App\Services\Pricing\PriceCatalogue::UNITS;
    $logoPath = public_path(config('ksg.logo'));
    $tableNumber = 0;
@endphp
<html><head><meta charset="utf-8"><title>{{ $config['title'] }}</title>
<style>
    @page { margin: 28px 32px 40px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #111a14; }
    .cover { text-align: center; padding-top: 10px; }
    .institution { font-size: 17px; font-weight: bold; color: #1b5e3b; letter-spacing: 1px; margin-top: 6px; }
    .tagline { font-style: italic; color: #555; margin-bottom: 14px; }
    .doc-title { font-size: 15px; font-weight: bold; margin: 8px 0 2px; }
    .basis { color: #333; }
    .stripe { height: 4px; background: #1b5e3b; margin: 10px 0; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    th { background: #1b5e3b; color: #fff; text-align: left; padding: 4px 5px; font-weight: bold; }
    td { padding: 3px 5px; border-bottom: 1px solid #e5e5e5; vertical-align: top; }
    tr:nth-child(even) td { background: #fbf8f2; }
    .num { text-align: right; }
    .meta th { background: #f1efe8; color: #111a14; font-size: 8px; text-transform: uppercase; }
    h2 { font-size: 12px; color: #1b5e3b; border-bottom: 2px solid #c5e000; padding-bottom: 3px; margin: 16px 0 4px; }
    .caption { font-weight: bold; margin: 4px 0; }
    .note { color: #555; margin: 0 0 6px; }
    .conditions p { margin: 0 0 4px; }
    .signature { margin-top: 40px; }
    .end { text-align: center; font-weight: bold; margin-top: 24px; letter-spacing: 1px; }
</style></head>
<body>
<div class="cover">
    @if (is_file($logoPath))
        <img src="data:image/png;base64,{{ base64_encode(file_get_contents($logoPath)) }}" alt="{{ config('ksg.institution') }} logo" style="height:60px;">
    @endif
    <div class="institution">{{ mb_strtoupper(config('ksg.institution')) }}</div>
    <div class="tagline">{{ $config['tagline'] }}</div>
    <div class="doc-title">{{ mb_strtoupper($config['title']) }}</div>
    <div class="basis">{{ $config['basis'] }}</div>
    <div class="basis">All figures in Kenya Shillings, inclusive of applicable taxes</div>
</div>
<div class="stripe"></div>
<table class="meta">
    <thead><tr><th>Document reference</th><th>Prices in effect on</th><th>Issued by</th><th>Generated</th></tr></thead>
    <tbody><tr><td>{{ $config['reference'] }}</td><td>{{ $sheet['date']->format('j F Y') }}</td><td>{{ $config['issued_by'] }}</td><td>{{ $sheet['generated_at']->format('j M Y H:i') }}</td></tr></tbody>
</table>

@if ($sheet['campuses']->isEmpty())
    <p>No campus has active prices on this date.</p>
@else
    @foreach ($sheet['sections'] as $section)
        @continue($section['rows']->isEmpty())
        @php $tableNumber++; @endphp
        <h2>{{ $section['title'] }}</h2>
        <p class="note">{{ $section['description'] }}</p>
        <div class="caption">Table {{ $tableNumber }}: {{ $section['title'] }} rates (Kshs.)</div>
        <table>
            <thead><tr><th>Item</th><th>Unit</th>@foreach ($sheet['campuses'] as $campus)<th class="num">{{ $campus->name }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach ($section['rows'] as $row)
                <tr>
                    <td>{{ $row['label'] }}</td>
                    <td>{{ $units[$row['unit']] ?? $row['unit'] }}</td>
                    @foreach ($sheet['campuses'] as $campus)
                        <td class="num">{{ ($row['prices'][$campus->id] ?? null) === null ? '—' : number_format($row['prices'][$campus->id]) }}</td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    @endforeach

    <h2>Conditions of charge</h2>
    <div class="conditions">
        @foreach ($config['conditions'] as $term => $text)
            <p><strong>{{ $term }}.</strong> {{ $text }}</p>
        @endforeach
    </div>

    <h2>Amendment record</h2>
    <table>
        <thead><tr><th>Issue</th><th>Subject of amendment</th><th>Reviewed by</th><th>Authorised by</th><th>Date</th></tr></thead>
        <tbody>
        @foreach ($sheet['amendments'] as $list)
            <tr>
                <td>{{ $list->reference }}</td>
                <td>{{ $list->module->label() }} prices, {{ $list->campus->name }}, effective {{ $list->periodLabel() }}</td>
                <td>{{ $list->approver?->name ?? '—' }}</td>
                <td>{{ $list->activator?->name ?? '—' }}</td>
                <td>{{ $list->activated_at?->format('j M Y') ?? '—' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

<div class="signature">
    <p>______________________________</p>
    <p><strong>{{ $config['signatory_name'] }}</strong><br>{{ $config['signatory_title'] }}</p>
    <p>Date: ______________________</p>
</div>
<div class="end">END OF CHARGE SHEET</div>
</body></html>
