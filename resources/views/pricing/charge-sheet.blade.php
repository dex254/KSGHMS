@extends('layouts.app')
@php
    $config = config('ksg.charge_sheet');
    $units = \App\Services\Pricing\PriceCatalogue::UNITS;
    $tableNumber = 0;
@endphp
@section('title', $config['title'])
@section('breadcrumbs')
    <x-crumb :href="route('pricing.index')">Pricing Settings</x-crumb>
    <x-crumb>Charge sheet</x-crumb>
@endsection
@section('content')
    <x-page-header :title="$config['title']" :eyebrow="$config['reference']"
                   :subtitle="'Campus prices in effect on '.$sheet['date']->format('j F Y').'. '.$config['basis'].'. All figures in Kenya Shillings, inclusive of applicable taxes.'">
        <x-slot:actions>
            <a href="{{ route('pricing.charge-sheet', ['date' => $sheet['date']->toDateString(), 'format' => 'pdf']) }}" class="ksg-btn-primary">Download PDF</a>
        </x-slot:actions>
    </x-page-header>

    <form method="GET" action="{{ route('pricing.charge-sheet') }}" class="ksg-card mb-6 flex flex-wrap items-end gap-3 p-4">
        <div class="w-full sm:w-52">
            <label class="ksg-label text-xs" for="cs_date">Prices in effect on</label>
            <input id="cs_date" type="date" name="date" value="{{ $sheet['date']->toDateString() }}" class="ksg-input mt-1 py-2">
        </div>
        <button class="ksg-btn-secondary">Show</button>
    </form>

    @if ($sheet['campuses']->isEmpty())
        <x-empty title="No prices in effect" message="No campus has active prices on this date. Activate price lists under Pricing Settings to build the charge sheet." class="ksg-card" />
    @else
        <div class="space-y-6">
            @foreach ($sheet['sections'] as $section)
                @continue($section['rows']->isEmpty())
                @php $tableNumber++; @endphp
                <section class="ksg-card" aria-labelledby="cs-{{ $section['module']->value }}">
                    <div class="px-5 py-4">
                        <h2 id="cs-{{ $section['module']->value }}" class="text-lg font-semibold">{{ $section['title'] }}</h2>
                        <p class="mt-1 text-sm text-neutral-600">Table {{ $tableNumber }}: {{ $section['description'] }}</p>
                    </div>
                    <div class="ksg-table-wrap border-t border-neutral-100">
                        <table class="ksg-table">
                            <thead><tr><th>Item</th><th>Unit</th>@foreach ($sheet['campuses'] as $campus)<th class="text-right">{{ $campus->name }}</th>@endforeach</tr></thead>
                            <tbody>
                            @foreach ($section['rows'] as $row)
                                <tr>
                                    <td class="font-medium">{{ $row['label'] }}@if ($row['kind'] === 'cost' && in_array($section['module']->value, ['housekeeping', 'conference'], true)) <span class="ksg-badge ml-1 bg-neutral-100 text-neutral-600 ring-neutral-300">internal cost</span>@endif</td>
                                    <td class="whitespace-nowrap text-sm text-neutral-600">{{ $units[$row['unit']] ?? $row['unit'] }}</td>
                                    @foreach ($sheet['campuses'] as $campus)
                                        <td class="text-right tabular-nums">{{ ($row['prices'][$campus->id] ?? null) === null ? '—' : number_format($row['prices'][$campus->id]) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endforeach

            <section class="ksg-card p-5" aria-labelledby="cs-conditions">
                <h2 id="cs-conditions" class="text-lg font-semibold">Conditions of charge</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    @foreach ($config['conditions'] as $term => $text)
                        <div><dt class="inline font-semibold">{{ $term }}.</dt> <dd class="inline text-neutral-700">{{ $text }}</dd></div>
                    @endforeach
                </dl>
            </section>

            <section class="ksg-card" aria-labelledby="cs-amendments">
                <h2 id="cs-amendments" class="px-5 py-4 text-lg font-semibold">Amendment record</h2>
                <div class="ksg-table-wrap border-t border-neutral-100">
                    <table class="ksg-table">
                        <thead><tr><th>Issue</th><th>Subject of amendment</th><th>Reviewed by</th><th>Authorised by</th><th>Date</th></tr></thead>
                        <tbody>
                        @foreach ($sheet['amendments'] as $list)
                            <tr>
                                <td class="whitespace-nowrap"><a href="{{ $list->url() }}" class="ksg-link">{{ $list->reference }}</a></td>
                                <td>{{ $list->module->label() }} prices, {{ $list->campus->name }}, effective {{ $list->periodLabel() }}</td>
                                <td>{{ $list->approver?->name ?? '—' }}</td>
                                <td>{{ $list->activator?->name ?? '—' }}</td>
                                <td class="whitespace-nowrap">{{ $list->activated_at?->format('j M Y') ?? '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    @endif
@endsection
