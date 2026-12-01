@extends('layouts.app')
@section('title', 'Pricing – '.$campus->name)
@section('breadcrumbs')
    <x-crumb :href="route('pricing.index')">Pricing Settings</x-crumb>
    <x-crumb>{{ $campus->name }}</x-crumb>
@endsection
@section('content')
    <x-page-header :title="$campus->name.' pricing'" eyebrow="Pricing Settings" subtitle="Current, scheduled and previous prices for each operational module at this campus.">
        <x-slot:actions>
            <a href="{{ route('pricing.rates', ['campus_id' => $campus->id]) }}" class="ksg-btn-secondary">Compare with charge sheet</a>
        </x-slot:actions>
    </x-page-header>

    <div class="space-y-6">
        @foreach (\App\Enums\OperationalModule::cases() as $module)
            @php
                $lists = $configurations[$module->value] ?? collect();
                $current = $lists->first(fn ($c) => $c->phase() === 'Current');
            @endphp
            <section class="ksg-card" aria-labelledby="m-{{ $module->value }}">
                <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 id="m-{{ $module->value }}" class="font-semibold">{{ $module->label() }}</h2>
                        <p class="text-sm text-neutral-500">
                            @if ($current)
                                Current prices <a href="{{ $current->url() }}" class="ksg-link">{{ $current->reference }}</a> · {{ $current->periodLabel() }}
                            @else
                                No prices currently in effect.
                            @endif
                        </p>
                    </div>
                    @if ($canManage)
                        <a href="{{ route('pricing.create', ['campus_id' => $campus->id, 'module' => $module->value]) }}" class="ksg-btn-secondary">{{ $current ? 'Update future prices' : 'Configure prices' }}</a>
                    @endif
                </div>

                @if ($current)
                    <div class="ksg-table-wrap border-t border-neutral-100">
                        <table class="ksg-table">
                            <thead><tr><th>Pricing category</th><th>Unit</th><th class="text-right">Unit price (KES)</th></tr></thead>
                            <tbody>
                            @foreach ($current->items as $item)
                                <tr><td class="font-medium">{{ $item->label }}</td><td class="text-neutral-600">{{ $catalogue::unitLabel($item->unit) }}</td><td class="text-right tabular-nums">{{ number_format((float) $item->unit_price, 2) }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if ($lists->isNotEmpty())
                    <details class="border-t border-neutral-100" @if (! $current) open @endif>
                        <summary class="cursor-pointer px-5 py-3 text-sm font-medium text-ksg-green">Pricing history ({{ $lists->count() }})</summary>
                        <div class="ksg-table-wrap">
                            <table class="ksg-table">
                                <thead><tr><th>Reference</th><th>Effective</th><th>Status</th><th>Configured by</th><th>Approved by</th><th>Created</th></tr></thead>
                                <tbody>
                                @foreach ($lists as $c)
                                    <tr>
                                        <td><a href="{{ $c->url() }}" class="ksg-link">{{ $c->reference }}</a></td>
                                        <td class="text-sm">{{ $c->periodLabel() }}</td>
                                        <td><span class="ksg-badge {{ $c->phaseBadge() }}">{{ $c->phase() }}</span></td>
                                        <td class="text-sm">{{ $c->configurer?->name }}</td>
                                        <td class="text-sm">{{ $c->approver?->name ?? '—' }}</td>
                                        <td class="text-sm text-neutral-500">{{ $c->created_at->format('j M Y') }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @endif
            </section>
        @endforeach
    </div>
@endsection
