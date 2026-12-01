@extends('layouts.app')
@php $units = \App\Services\Pricing\PriceCatalogue::UNITS; @endphp
@section('title', 'Charge sheet rates')
@section('breadcrumbs')
    <x-crumb :href="route('pricing.index')">Pricing Settings</x-crumb>
    <x-crumb>Charge sheet rates</x-crumb>
@endsection
@section('content')
    <x-page-header title="Charge sheet rates" :eyebrow="\App\Services\Pricing\ChargeSheet::REFERENCE"
                   subtitle="The rates of the consolidated charge sheet beside the prices in effect at the campus, and how each price is applied to the figures staff enter. Changes go through approval before they apply.">
        <x-slot:actions>
            <a href="{{ route('pricing.charge-sheet') }}" class="ksg-btn-secondary">Printable charge sheet</a>
        </x-slot:actions>
    </x-page-header>

    <form method="GET" action="{{ route('pricing.rates') }}" class="ksg-card mb-6 flex flex-wrap items-end gap-3 p-4">
        <div class="w-full sm:w-64">
            <label class="ksg-label text-xs" for="r_campus">Campus</label>
            <select id="r_campus" name="campus_id" class="ksg-input mt-1 py-2">
                @foreach ($campuses as $c)<option value="{{ $c->id }}" @selected($c->id === $campus?->id)>{{ $c->name }}</option>@endforeach
            </select>
        </div>
        <button class="ksg-btn-secondary">Show</button>
    </form>

    @if (! $campus)
        <x-empty title="No campus available" message="You are not assigned to an active campus." class="ksg-card" />
    @else
        @unless ($onSheet)
            <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
                The charge sheet has no rates for {{ $campus->name }}. Its prices are configured directly.
            </div>
        @endunless

        <div class="space-y-6">
            @foreach ($modules as $m)
                <section class="ksg-card" aria-labelledby="rates-{{ $m['module']->value }}">
                    <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <h2 id="rates-{{ $m['module']->value }}" class="font-semibold">{{ $m['module']->label() }}</h2>
                            <p class="text-sm text-neutral-500">
                                @if ($m['current'])
                                    In effect: <a href="{{ $m['current']->url() }}" class="ksg-link">{{ $m['current']->reference }}</a> · {{ $m['current']->periodLabel() }}
                                @else
                                    No prices in effect, so records are not priced.
                                @endif
                                @if ($onSheet)
                                    · {{ $m['differences'] === 0 ? 'Matches the charge sheet' : $m['differences'].' price(s) differ from the charge sheet' }}
                                @endif
                            </p>
                        </div>
                        @if ($canManage)
                            <div class="flex flex-wrap gap-2">
                                @if ($m['open'])
                                    <a href="{{ $m['open']->url() }}" class="ksg-btn-secondary">Open {{ $m['open']->reference }} ({{ strtolower($m['open']->status->label()) }})</a>
                                @else
                                    @if ($onSheet)
                                        <a href="{{ route('pricing.create', ['campus_id' => $campus->id, 'module' => $m['module']->value, 'source' => 'charge-sheet']) }}" class="ksg-btn-primary">Apply charge sheet rates</a>
                                    @endif
                                    <a href="{{ route('pricing.create', ['campus_id' => $campus->id, 'module' => $m['module']->value]) }}" class="ksg-btn-secondary">{{ $m['current'] ? 'Change prices' : 'Configure prices' }}</a>
                                @endif
                            </div>
                        @endif
                    </div>
                    <div class="ksg-table-wrap border-t border-neutral-100">
                        <table class="ksg-table">
                            <thead><tr><th>Pricing item</th><th>How it is applied</th><th>Type</th>@if ($onSheet)<th class="text-right">Charge sheet (KES)</th>@endif<th class="text-right">In effect (KES)</th>@if ($onSheet)<th class="text-right">Difference</th>@endif</tr></thead>
                            <tbody>
                            @foreach ($m['items'] as $item)
                                @php $diff = $item['sheet'] !== null && $item['current'] !== null ? $item['current'] - $item['sheet'] : null; @endphp
                                <tr>
                                    <td><span class="font-medium">{{ $item['label'] }}</span><span class="block text-xs text-neutral-500">{{ $units[$item['unit']] ?? $item['unit'] }}{{ $item['required'] ? '' : ' · optional' }}</span></td>
                                    <td class="text-sm text-neutral-600">{{ $item['rule'] }}</td>
                                    <td><span @class(['ksg-badge', 'bg-emerald-50 text-emerald-800 ring-emerald-300' => $item['kind'] === 'revenue', 'bg-neutral-100 text-neutral-700 ring-neutral-300' => $item['kind'] === 'cost'])>{{ $item['kind'] }}</span></td>
                                    @if ($onSheet)<td class="text-right tabular-nums">{{ $item['sheet'] === null ? '—' : number_format($item['sheet'], 2) }}</td>@endif
                                    <td class="text-right font-medium tabular-nums">{{ $item['current'] === null ? '—' : number_format($item['current'], 2) }}</td>
                                    @if ($onSheet)
                                        <td @class(['text-right tabular-nums text-sm', 'text-amber-700' => $diff !== null && $diff != 0 || ($item['sheet'] !== null && $item['current'] === null)])>
                                            @if ($item['sheet'] === null) —
                                            @elseif ($item['current'] === null) Not set
                                            @elseif ($diff == 0) Same
                                            @else {{ $diff > 0 ? '+' : '' }}{{ number_format($diff, 2) }}
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endforeach
        </div>
    @endif
@endsection
