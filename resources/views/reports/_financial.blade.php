{{-- Volumes, revenues and costs by day, week or month: every amount is the sum of the records' calculated prices. --}}
@php
    $f = $report['financial'];
    $headings = ['volume' => 'Volumes', 'revenue' => 'Revenues (KES)', 'cost' => 'Costs (KES)', 'net' => 'Net (KES)'];
    $fmt = fn (array $row, $value) => number_format((float) $value, $row['money'] ? 2 : 0);
@endphp
<section class="ksg-card" aria-labelledby="sec-financial">
    <div class="flex flex-wrap items-baseline justify-between gap-2 px-5 py-4">
        <h2 id="sec-financial" class="text-lg font-semibold">Financial summary</h2>
        <span class="text-xs text-neutral-500">{{ $f['unit_label'] }} columns · amounts calculated from campus prices on each record</span>
    </div>
    @if ($f['unpriced'] > 0)
        <p class="mx-5 mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900" role="status">
            {{ $f['unpriced'] }} record(s) in this period had no active campus prices, so they add volumes but no amounts.
        </p>
    @endif
    <div class="ksg-table-wrap max-h-[36rem] overflow-auto border-t border-neutral-100">
        <table class="ksg-table">
            <thead class="sticky top-0">
                <tr>
                    <th class="sticky left-0 z-10 bg-inherit">Indicator</th>
                    @foreach ($f['buckets'] as $label)<th class="whitespace-nowrap text-right">{{ $label }}</th>@endforeach
                    <th class="text-right">TOTAL</th>
                </tr>
            </thead>
            <tbody>
            @foreach ($f['rows'] as $key => $row)
                @if ($loop->first || $f['rows'][array_keys($f['rows'])[$loop->index - 1]]['group'] !== $row['group'])
                    <tr><td colspan="{{ count($f['buckets']) + 2 }}" class="bg-ksg-cream text-xs font-semibold uppercase tracking-wide text-neutral-600">{{ $headings[$row['group']] }}</td></tr>
                @endif
                @php $isTotal = in_array($key, ['revenue_total', 'cost_total', 'net'], true); @endphp
                <tr @class(['font-semibold' => $isTotal])>
                    <td class="sticky left-0 whitespace-nowrap bg-white">{{ $row['label'] }}</td>
                    @foreach ($f['buckets'] as $bucket => $label)
                        <td class="text-right tabular-nums">{{ $fmt($row, $row['values'][$bucket] ?? 0) }}</td>
                    @endforeach
                    <td class="text-right font-semibold tabular-nums">{{ $fmt($row, $row['total']) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>
