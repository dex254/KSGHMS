{{-- Amounts each pricing item produced on submitted records: $breakdown from PricingBreakdown, $showCampuses for per-campus columns. --}}
@php $units = \App\Services\Pricing\PriceCatalogue::UNITS; $showCampuses ??= false; @endphp
@if ($breakdown['rows'] === [])
    <x-empty title="Nothing priced yet" message="No submitted records were priced in this selection." class="border-t border-neutral-100" />
@else
    <div class="ksg-table-wrap border-t border-neutral-100">
        <table class="ksg-table">
            <thead><tr>
                <th>Pricing item</th><th>Type</th><th class="text-right">Records</th><th class="text-right">Quantity</th><th class="text-right">Unit price (KES)</th>
                @if ($showCampuses)@foreach ($breakdown['campuses'] as $campus)<th class="text-right">{{ $campus->code }}</th>@endforeach @endif
                <th class="text-right">Amount (KES)</th>
            </tr></thead>
            <tbody>
            @foreach ($breakdown['rows'] as $row)
                <tr>
                    <td><span class="font-medium">{{ $row['label'] }}</span><span class="block text-xs text-neutral-500">{{ $units[$row['unit']] ?? $row['unit'] }}</span></td>
                    <td><span @class(['ksg-badge', 'bg-emerald-50 text-emerald-800 ring-emerald-300' => $row['kind'] === 'revenue', 'bg-neutral-100 text-neutral-700 ring-neutral-300' => $row['kind'] === 'cost'])>{{ $row['kind'] }}</span></td>
                    <td class="text-right tabular-nums">{{ number_format($row['records']) }}</td>
                    <td class="text-right tabular-nums">{{ number_format($row['quantity']) }}</td>
                    <td class="text-right tabular-nums">
                        {{ $row['min_rate'] == $row['max_rate'] ? number_format($row['min_rate'], 2) : number_format($row['min_rate'], 2).' – '.number_format($row['max_rate'], 2) }}
                        @if ($row['min_rate'] != $row['max_rate'])<span class="block text-xs text-neutral-500">average {{ number_format($row['average_rate'], 2) }}</span>@endif
                    </td>
                    @if ($showCampuses)
                        @foreach ($breakdown['campuses'] as $campus)<td class="text-right tabular-nums">{{ isset($row['by_campus'][$campus->id]) ? number_format($row['by_campus'][$campus->id], 2) : '—' }}</td>@endforeach
                    @endif
                    <td class="text-right font-semibold tabular-nums">{{ number_format($row['amount'], 2) }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot>
                @foreach (['revenue' => 'Total revenue', 'cost' => 'Total cost'] as $kind => $label)
                    @continue(! collect($breakdown['rows'])->contains('kind', $kind))
                    <tr class="bg-ksg-cream font-semibold">
                        <td class="px-4 py-3" colspan="{{ 5 + ($showCampuses ? $breakdown['campuses']->count() : 0) }}">{{ $label }} · {{ number_format($breakdown['records']) }} record(s)</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ number_format($breakdown['totals'][$kind], 2) }}</td>
                    </tr>
                @endforeach
            </tfoot>
        </table>
    </div>
@endif
