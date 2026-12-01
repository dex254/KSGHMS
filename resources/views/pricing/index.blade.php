@extends('layouts.app')
@section('title', 'Pricing Settings')
@section('breadcrumbs')
    <x-crumb>Pricing Settings</x-crumb>
@endsection
@section('content')
    @php $modules = \App\Enums\OperationalModule::cases(); @endphp
    <x-page-header title="Pricing Settings" subtitle="Each campus has its own approved prices. They are applied automatically to daily catering, housekeeping, hospitality and conference records; staff enter quantities only.">
        <x-slot:actions>
            <a href="{{ route('pricing.rates') }}" class="ksg-btn-secondary">Charge sheet rates</a>
            <a href="{{ route('pricing.charge-sheet') }}" class="ksg-btn-secondary">Printable charge sheet</a>
            <a href="{{ route('pricing.history') }}" class="ksg-btn-secondary">Pricing history</a>
            @if ($canManage)
                <a href="{{ route('pricing.create') }}" class="ksg-btn-primary">Configure prices</a>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($awaiting->isNotEmpty())
        <section class="mb-6 ksg-card" aria-labelledby="awaiting-heading">
            <h2 id="awaiting-heading" class="px-5 py-4 font-semibold">Awaiting approval or activation</h2>
            <ul class="divide-y divide-neutral-100 border-t border-neutral-100">
                @foreach ($awaiting as $c)
                    <li class="flex flex-col gap-1 px-5 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                        <span><a href="{{ $c->url() }}" class="ksg-link">{{ $c->reference }}</a> · {{ $c->campus->name }} · {{ $c->module->label() }} · from {{ $c->effective_from->format('j M Y') }} · by {{ $c->configurer->name }}</span>
                        <span class="ksg-badge {{ $c->status->badge() }}">{{ $c->status->label() }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="ksg-card" aria-labelledby="matrix-heading">
        <div class="px-5 py-4">
            <h2 id="matrix-heading" class="font-semibold">Current prices by campus</h2>
            <p class="text-sm text-neutral-500">Open a campus to view its current, previous and scheduled prices.</p>
        </div>
        <div class="ksg-table-wrap border-t border-neutral-100">
            <table class="ksg-table">
                <thead><tr><th>Campus</th>@foreach ($modules as $m)<th>{{ $m->label() }}</th>@endforeach</tr></thead>
                <tbody>
                @foreach ($campuses as $campus)
                    <tr>
                        <td class="font-medium"><a href="{{ route('pricing.campus', $campus) }}" class="ksg-link">{{ $campus->name }}</a></td>
                        @foreach ($modules as $m)
                            @php $cell = $matrix[$campus->id][$m->value]; @endphp
                            <td class="text-sm">
                                @if ($cell['current'])
                                    <a href="{{ $cell['current']->url() }}" class="ksg-link">{{ $cell['current']->reference }}</a>
                                    <span class="block text-xs text-neutral-500">since {{ $cell['current']->effective_from->format('j M Y') }}</span>
                                @else
                                    <span class="text-amber-700">Not configured</span>
                                @endif
                                @if ($cell['scheduled'])
                                    <span class="block text-xs text-sky-800">Changes {{ $cell['scheduled']->effective_from->format('j M Y') }}</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="mt-6 ksg-card" aria-labelledby="comparison-heading">
        <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 id="comparison-heading" class="font-semibold">Price differences between campuses</h2>
                <p class="text-sm text-neutral-500">Current unit prices in KES. Lowest price in green, highest in amber. Category prices left blank use the module's default rate.</p>
            </div>
            <nav class="flex flex-wrap gap-1" aria-label="Module">
                @foreach ($modules as $m)
                    <a href="{{ route('pricing.index', array_merge(request()->query(), ['module' => $m->value])) }}#comparison-heading" @class(['rounded-lg px-3 py-2 text-sm font-medium', 'bg-ksg-green text-white' => $m === $module, 'bg-white text-neutral-700 ring-1 ring-neutral-200 hover:bg-neutral-50' => $m !== $module])>{{ $m->label() }}</a>
                @endforeach
            </nav>
        </div>
        <div class="ksg-table-wrap border-t border-neutral-100">
            <table class="ksg-table">
                <thead><tr><th>Pricing category</th>@foreach ($campuses as $campus)<th class="text-right">{{ $campus->code }}</th>@endforeach<th class="text-right">Spread</th></tr></thead>
                <tbody>
                @foreach ($comparison as $row)
                    <tr>
                        <td><span class="font-medium">{{ $row['label'] }}</span><span class="block text-xs text-neutral-500">{{ \App\Services\Pricing\PriceCatalogue::unitLabel($row['unit']) }}</span></td>
                        @foreach ($campuses as $campus)
                            @php $price = $row['prices'][$campus->id]; @endphp
                            <td @class(['text-right tabular-nums',
                                'ksg-cell-green' => $price !== null && $row['spread'] && $price == $row['min'],
                                'ksg-cell-amber' => $price !== null && $row['spread'] && $price == $row['max']])>{{ $price === null ? '—' : number_format($price, 2) }}</td>
                        @endforeach
                        <td class="text-right tabular-nums text-neutral-600">{{ $row['spread'] === null ? '—' : number_format($row['spread'], 2) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="mt-6 ksg-card" aria-labelledby="upcoming-heading">
        <h2 id="upcoming-heading" class="px-5 py-4 font-semibold">Upcoming price changes</h2>
        @if ($upcoming->isEmpty())
            <x-empty title="No scheduled price changes" class="border-t border-neutral-100" />
        @else
            <ul class="divide-y divide-neutral-100 border-t border-neutral-100">
                @foreach ($upcoming as $c)
                    <li class="flex flex-col gap-1 px-5 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                        <span><a href="{{ $c->url() }}" class="ksg-link">{{ $c->reference }}</a> · {{ $c->campus->name }} · {{ $c->module->label() }}</span>
                        <span class="text-neutral-600">Takes effect {{ $c->effective_from->format('l j M Y') }} · activated by {{ $c->activator?->name }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="mt-6" aria-labelledby="financial-heading">
        <h2 id="financial-heading" class="mb-3 font-semibold">Consolidated financial performance</h2>
        <x-period-filter :action="route('pricing.index')" :period="$period">
            <x-slot:extra><input type="hidden" name="module" value="{{ $module->value }}"></x-slot:extra>
        </x-period-filter>
        @php
            $totals = ['cost' => 0, 'revenue' => 0];
            $unpriced = 0;
        @endphp
        <div class="mt-4 ksg-card">
            <p class="px-5 py-3 text-sm text-neutral-500">{{ $period->label }} · projected amounts of submitted records, at the prices that applied to each record.</p>
            <div class="ksg-table-wrap border-t border-neutral-100">
                <table class="ksg-table">
                    <thead><tr>
                        <th>Campus</th>
                        <th class="text-right">Catering cost</th>
                        <th class="text-right">Accommodation revenue</th>
                        <th class="text-right">Housekeeping cost</th>
                        <th class="text-right">Hospitality cost</th>
                        <th class="text-right">Conference revenue</th>
                        <th class="text-right">Total cost</th>
                        <th class="text-right">Total revenue</th>
                        <th class="text-right">Net</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($campuses as $campus)
                        @php
                            $f = $financials[$campus->id] ?? [];
                            $cost = collect($f)->sum('cost');
                            $revenue = collect($f)->sum('revenue');
                            $totals['cost'] += $cost;
                            $totals['revenue'] += $revenue;
                            $unpriced += collect($f)->sum('unpriced');
                        @endphp
                        <tr>
                            <td class="font-medium">{{ $campus->name }}</td>
                            <td class="text-right tabular-nums">{{ number_format($f['catering']['cost'] ?? 0, 2) }}</td>
                            <td class="text-right tabular-nums">{{ number_format($f['housekeeping']['revenue'] ?? 0, 2) }}</td>
                            <td class="text-right tabular-nums">{{ number_format($f['housekeeping']['cost'] ?? 0, 2) }}</td>
                            <td class="text-right tabular-nums">{{ number_format($f['hospitality']['cost'] ?? 0, 2) }}</td>
                            <td class="text-right tabular-nums">{{ number_format($f['conference']['revenue'] ?? 0, 2) }}</td>
                            <td class="text-right font-medium tabular-nums">{{ number_format($cost, 2) }}</td>
                            <td class="text-right font-medium tabular-nums">{{ number_format($revenue, 2) }}</td>
                            <td @class(['text-right font-semibold tabular-nums', 'text-red-700' => $revenue - $cost < 0])>{{ number_format($revenue - $cost, 2) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="bg-ksg-cream font-semibold">
                            <td class="px-4 py-3" colspan="6">All campuses (KES)</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ number_format($totals['cost'], 2) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ number_format($totals['revenue'], 2) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ number_format($totals['revenue'] - $totals['cost'], 2) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            @if ($unpriced > 0)
                <p class="border-t border-neutral-100 px-5 py-3 text-xs text-amber-800">{{ number_format($unpriced) }} submitted record(s) in this period had no active prices and are not included in the amounts.</p>
            @endif
        </div>

        <div class="mt-6 ksg-card" aria-labelledby="breakdown-heading">
            <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 id="breakdown-heading" class="font-semibold">Pricing breakdown – {{ $module->label() }}</h2>
                    <p class="text-sm text-neutral-500">{{ $period->label }} · what each price earned or cost on submitted records, by campus.</p>
                </div>
                <nav class="flex flex-wrap gap-1" aria-label="Breakdown module">
                    @foreach ($modules as $m)
                        <a href="{{ route('pricing.index', array_merge(request()->query(), ['module' => $m->value])) }}#breakdown-heading" @class(['rounded-lg px-3 py-2 text-sm font-medium', 'bg-ksg-green text-white' => $m === $module, 'bg-white text-neutral-700 ring-1 ring-neutral-200 hover:bg-neutral-50' => $m !== $module])>{{ $m->label() }}</a>
                    @endforeach
                </nav>
            </div>
            @include('pricing._breakdown', ['breakdown' => $breakdown, 'showCampuses' => $campuses->count() > 1])
        </div>
    </section>
@endsection
