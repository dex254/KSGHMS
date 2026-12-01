{{-- Read-only campus prices and live projected amounts. Staff enter quantities only; prices come from Pricing Settings. --}}
@php
    $units = \App\Services\Pricing\PriceCatalogue::UNITS;
    $terms = $pricingSheet['terms'] ?? [];
    $kinds = collect($terms)->pluck('kind')->unique();
    $isHousekeeping = $module === \App\Enums\OperationalModule::Housekeeping;
@endphp
<x-form-section title="Applicable Prices" :description="$isHousekeeping
    ? 'Housekeeping operational cost – calculated automatically from the campus prices. Accommodation revenue comes from the hostel rates entered above.'
    : $pricingAmountLabel.' – calculated automatically from the campus prices. You do not need to enter prices.'">
    @if (! $pricingSheet)
        <div class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
            No active prices apply to <strong>{{ $campus?->name ?? 'this campus' }}</strong> on this date yet, so {{ $isHousekeeping ? 'the housekeeping operational cost cannot be calculated. Accommodation revenue is still taken from the hostel rates entered above' : 'no amounts can be calculated' }}.
            @if ($record->prices_frozen_at)
                This record was submitted without prices and keeps no projected amounts.
            @elseif (app(\App\Services\Records\RecordWorkflow::class)->pricingRequired())
                You can save it as a draft; it can be submitted once the campus prices have been approved and activated.
            @else
                Amounts are calculated automatically when the record is saved after prices are activated. If you submit now, the record will have no projected amounts.
            @endif
        </div>
    @else
        <div class="mb-4 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-neutral-600">
            <span>{{ $campus?->name }} price list <strong class="text-ksg-ink">{{ $pricingSheet['configuration']['reference'] }}</strong></span>
            <span>Effective {{ \Illuminate\Support\Carbon::parse($pricingSheet['configuration']['effective_from'])->format('j M Y') }}{{ $pricingSheet['configuration']['effective_to'] ? ' – '.\Illuminate\Support\Carbon::parse($pricingSheet['configuration']['effective_to'])->format('j M Y') : '' }}</span>
            @if ($pricingSheet['frozen'])
                <span class="ksg-badge bg-ksg-brown-50 text-ksg-brown ring-ksg-brown/30">Prices fixed at submission</span>
            @endif
        </div>
        @if (! $pricingSheet['frozen'] && ($campuses->count() > 1 || $record->exists === false))
            <p class="mb-3 text-xs text-neutral-500">If you change the campus or date, the record is priced with the prices for that campus and date when it is saved.</p>
        @endif

        <script type="application/json" data-pricing-terms>@json($terms)</script>
        <output name="calc_nights" data-calc="nights" data-fields="calc_days" hidden></output>

        <div class="ksg-table-wrap rounded-xl border border-neutral-200">
            <table class="ksg-table">
                <thead><tr><th>Pricing category</th><th class="text-right">Unit price (KES)</th><th class="text-right">Quantity</th><th class="text-right">Amount (KES)</th></tr></thead>
                <tbody>
                @foreach ($terms as $index => $term)
                    <tr data-pricing-row="{{ $index }}">
                        <td>
                            <span class="font-medium">{{ $term['label'] }}</span>
                            <span class="block text-xs text-neutral-500">{{ $units[$term['unit']] ?? $term['unit'] }}@if ($kinds->count() > 1) · {{ $term['kind'] }}@endif</span>
                        </td>
                        <td class="text-right tabular-nums">{{ number_format($term['rate'], 2) }}</td>
                        <td class="text-right tabular-nums"><output data-pricing-qty="{{ $index }}">0</output></td>
                        <td class="text-right font-medium tabular-nums"><output data-pricing-amount="{{ $index }}">0.00</output></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <dl class="mt-4 grid gap-4 sm:grid-cols-2">
            @foreach (['cost' => 'Projected cost', 'revenue' => 'Projected revenue'] as $kind => $label)
                @if ($kinds->contains($kind))
                    <div class="rounded-xl bg-ksg-green px-4 py-3 text-white">
                        <dt class="text-xs text-white/80">{{ $label }}</dt>
                        <dd class="mt-1 text-xl font-bold tabular-nums">KES <output data-pricing-total="{{ $kind }}">0.00</output></dd>
                    </div>
                @endif
            @endforeach
        </dl>
        <p class="mt-2 text-xs text-neutral-500">Rows shown faded do not apply to the figures entered. Final amounts are calculated on the server when you save.</p>
    @endif
</x-form-section>
