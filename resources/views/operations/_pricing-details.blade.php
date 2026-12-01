{{-- Projected amounts stored with the record, using the unit prices that applied to it. --}}
@php
    $snapshot = $record->pricing_snapshot;
    $units = \App\Services\Pricing\PriceCatalogue::UNITS;
@endphp
<x-form-section title="Projected financials" :description="$pricingAmountLabel">
    @if (! $snapshot)
        <p class="text-sm text-neutral-500">No campus prices applied to this record{{ $record->prices_frozen_at ? ' when it was submitted' : ' yet' }}, so no amounts were calculated.</p>
    @else
        <dl class="grid gap-4 sm:grid-cols-2">
            @foreach (['projected_cost' => 'Projected cost', 'projected_revenue' => 'Projected revenue'] as $field => $label)
                @if ($record->{$field} !== null)
                    <div class="rounded-xl bg-ksg-green px-4 py-3 text-white">
                        <dt class="text-xs text-white/80">{{ $label }}</dt>
                        <dd class="mt-1 text-xl font-bold tabular-nums">KES {{ number_format((float) $record->{$field}, 2) }}</dd>
                    </div>
                @endif
            @endforeach
        </dl>
        @if (! empty($snapshot['lines']))
            <div class="ksg-table-wrap mt-4 rounded-xl border border-neutral-200">
                <table class="ksg-table">
                    <thead><tr><th>Pricing category</th><th class="text-right">Unit price (KES)</th><th class="text-right">Quantity</th><th class="text-right">Amount (KES)</th></tr></thead>
                    <tbody>
                    @foreach ($snapshot['lines'] as $line)
                        <tr>
                            <td><span class="font-medium">{{ $line['label'] }}</span><span class="block text-xs text-neutral-500">{{ $units[$line['unit']] ?? $line['unit'] }} · {{ $line['kind'] }}</span></td>
                            <td class="text-right tabular-nums">{{ number_format($line['rate'], 2) }}</td>
                            <td class="text-right tabular-nums">{{ number_format($line['quantity']) }}</td>
                            <td class="text-right font-medium tabular-nums">{{ number_format($line['amount'], 2) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <p class="mt-3 text-xs text-neutral-500">
            Price list
            @if ($record->pricingConfiguration && auth()->user()->can('view', $record->pricingConfiguration))
                <a href="{{ $record->pricingConfiguration->url() }}" class="ksg-link">{{ $snapshot['configuration']['reference'] }}</a>
            @else
                {{ $snapshot['configuration']['reference'] }}
            @endif
            (effective {{ \Illuminate\Support\Carbon::parse($snapshot['configuration']['effective_from'])->format('j M Y') }}).
            @if ($record->prices_frozen_at)
                Unit prices fixed on {{ $record->prices_frozen_at->format('j M Y H:i') }}; later price changes do not affect this record.
            @else
                Draft: amounts follow the active prices until the record is submitted.
            @endif
        </p>
    @endif
</x-form-section>
