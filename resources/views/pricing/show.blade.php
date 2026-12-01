@extends('layouts.app')
@section('title', $configuration->reference)
@section('breadcrumbs')
    <x-crumb :href="route('pricing.index')">Pricing Settings</x-crumb>
    <x-crumb :href="route('pricing.campus', $configuration->campus)">{{ $configuration->campus->name }}</x-crumb>
    <x-crumb>{{ $configuration->reference }}</x-crumb>
@endsection
@section('content')
    @php
        $baseline = $impact['baseline'];
        $money = fn ($v) => $v === null ? '—' : 'KES '.number_format($v, 2);
    @endphp
    <x-page-header :eyebrow="$configuration->reference" :title="$configuration->displayTitle()" :subtitle="'Effective '.$configuration->periodLabel()">
        <x-slot:actions>
            <span class="ksg-badge {{ $configuration->phaseBadge() }}">{{ $configuration->phase() }}</span>
        </x-slot:actions>
    </x-page-header>

    @if ($configuration->status === \App\Enums\PricingStatus::Rejected && $configuration->rejection_reason)
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <strong>Returned for correction</strong> by {{ $configuration->rejecter?->name }} on {{ $configuration->rejected_at?->format('j M Y H:i') }}: {{ $configuration->rejection_reason }}
        </div>
    @endif
    @if ($configuration->status === \App\Enums\PricingStatus::Superseded && $configuration->replacedBy)
        <div class="mb-6 rounded-xl border border-ksg-brown/20 bg-ksg-brown-50 px-4 py-3 text-sm text-ksg-brown">
            Replaced by <a href="{{ $configuration->replacedBy->url() }}" class="ksg-link">{{ $configuration->replacedBy->reference }}</a> before it took effect.
        </div>
    @endif

    <div class="mb-6 flex flex-wrap gap-2">
        @can('update', $configuration)
            <a href="{{ route('pricing.edit', $configuration) }}" class="ksg-btn-primary">Edit prices</a>
            <form method="POST" action="{{ route('pricing.submit', $configuration) }}">@csrf<button class="ksg-btn-secondary">Submit for approval</button></form>
        @endcan
        @can('activate', $configuration)
            <form method="POST" action="{{ route('pricing.activate', $configuration) }}" data-confirm="Activate these prices from {{ $configuration->effective_from->format('j M Y') }}? Any prices currently in effect for this campus and module end the day before.">
                @csrf<button class="ksg-btn-primary">Activate pricing</button>
            </form>
        @endcan
        @can('delete', $configuration)
            <form method="POST" action="{{ route('pricing.destroy', $configuration) }}" data-confirm="Discard this draft price list?">@csrf @method('DELETE')<button class="ksg-btn-danger">Discard draft</button></form>
        @endcan
        @can('create', \App\Models\PricingConfiguration::class)
            <a href="{{ route('pricing.create', ['campus_id' => $configuration->campus_id, 'module' => $configuration->module->value]) }}" class="ksg-btn-secondary">Update future prices</a>
        @endcan
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <section class="ksg-card" aria-labelledby="prices-heading">
                <div class="px-5 py-4">
                    <h2 id="prices-heading" class="font-semibold">Unit prices</h2>
                    <p class="text-sm text-neutral-500">
                        @if ($baseline)
                            Compared with <a href="{{ $baseline->url() }}" class="ksg-link">{{ $baseline->reference }}</a> ({{ $baseline->periodLabel() }}).
                        @else
                            No earlier prices to compare with.
                        @endif
                    </p>
                </div>
                <div class="ksg-table-wrap border-t border-neutral-100">
                    <table class="ksg-table">
                        <thead><tr><th>Pricing category</th><th>Unit</th>@if ($baseline)<th class="text-right">Previous</th>@endif<th class="text-right">Unit price (KES)</th>@if ($baseline)<th class="text-right">Change</th>@endif</tr></thead>
                        <tbody>
                        @forelse ($configuration->items as $item)
                            @php
                                $previous = $baselineRates[$item->pricing_key] ?? null;
                                $price = (float) $item->unit_price;
                            @endphp
                            <tr>
                                <td><span class="font-medium">{{ $item->label }}</span>@if ($rule = $catalogue->rule($configuration->module, $item->pricing_key))<span class="block text-xs text-neutral-500">{{ $rule }}</span>@endif</td>
                                <td class="text-sm text-neutral-600">{{ $catalogue::unitLabel($item->unit) }}</td>
                                @if ($baseline)<td class="text-right tabular-nums text-neutral-500">{{ $previous === null ? '—' : number_format($previous, 2) }}</td>@endif
                                <td class="text-right font-medium tabular-nums">{{ number_format($price, 2) }}</td>
                                @if ($baseline)
                                    <td @class(['text-right tabular-nums text-sm', 'text-red-700' => $previous !== null && $price > $previous, 'text-emerald-700' => $previous !== null && $price < $previous])>
                                        @if ($previous === null) New
                                        @elseif ($price == $previous) —
                                        @else {{ $price > $previous ? '+' : '' }}{{ number_format($price - $previous, 2) }}@if ($previous > 0) ({{ $price > $previous ? '+' : '' }}{{ number_format(($price - $previous) / $previous * 100, 1) }}%)@endif
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-neutral-500">No prices entered yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="ksg-card" aria-labelledby="breakdown-heading">
                <div class="px-5 py-4">
                    <h2 id="breakdown-heading" class="font-semibold">Pricing breakdown</h2>
                    <p class="text-sm text-neutral-500">What each price in this list has earned or cost on the submitted records priced with it.</p>
                </div>
                @include('pricing._breakdown', ['breakdown' => $breakdown])
            </section>

            <section class="ksg-card p-5" aria-labelledby="impact-heading">
                <h2 id="impact-heading" class="font-semibold">Financial implications</h2>
                <p class="mt-1 text-sm text-neutral-500">
                    The {{ number_format($impact['records']) }} submitted {{ strtolower($configuration->module->label()) }} record(s) at {{ $configuration->campus->name }}
                    from {{ $impact['from']->format('j M') }} to {{ $impact['to']->format('j M Y') }}, priced with {{ $baseline ? 'the previous prices and with these prices' : 'these prices' }}.
                    Historical records keep the prices they were submitted with; this is an estimate only.
                </p>
                <div class="mt-4 ksg-table-wrap rounded-xl border border-neutral-200">
                    <table class="ksg-table">
                        <thead><tr><th></th>@if ($baseline)<th class="text-right">Previous prices</th>@endif<th class="text-right">These prices</th>@if ($baseline)<th class="text-right">Difference</th>@endif</tr></thead>
                        <tbody>
                        @foreach (['cost' => 'Projected cost', 'revenue' => 'Projected revenue'] as $kind => $label)
                            @continue($impact['proposed'][$kind] === null && ($impact['current'][$kind] ?? null) === null)
                            @php
                                $old = $impact['current'][$kind] ?? null;
                                $new = $impact['proposed'][$kind] ?? 0;
                            @endphp
                            <tr>
                                <td class="font-medium">{{ $label }}</td>
                                @if ($baseline)<td class="text-right tabular-nums">{{ $money($old ?? 0) }}</td>@endif
                                <td class="text-right tabular-nums">{{ $money($new) }}</td>
                                @if ($baseline)<td class="text-right font-semibold tabular-nums">{{ ($new - ($old ?? 0)) >= 0 ? '+' : '' }}{{ $money($new - ($old ?? 0)) }}</td>@endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            @if ($configuration->status === \App\Enums\PricingStatus::PendingApproval || $configuration->status === \App\Enums\PricingStatus::Approved)
                @canany(['approve', 'reject'], $configuration)
                    <section class="ksg-card p-5" aria-labelledby="decision-heading">
                        <h2 id="decision-heading" class="font-semibold">Approval</h2>
                        <div class="mt-4 grid gap-4 md:grid-cols-2">
                            @can('approve', $configuration)
                                <form method="POST" action="{{ route('pricing.approve', $configuration) }}" class="rounded-xl border border-neutral-200 p-4" data-confirm="Approve these prices?">
                                    @csrf
                                    <label for="approve_note" class="ksg-label">Approval note (optional)</label>
                                    <textarea id="approve_note" name="note" rows="2" class="ksg-input mt-1.5"></textarea>
                                    <button class="ksg-btn-primary mt-3">Approve pricing</button>
                                </form>
                            @endcan
                            @can('reject', $configuration)
                                <form method="POST" action="{{ route('pricing.reject', $configuration) }}" class="rounded-xl border border-red-100 bg-red-50/40 p-4">
                                    @csrf
                                    <label for="reject_reason" class="ksg-label">Return for correction — reason</label>
                                    <textarea id="reject_reason" name="reason" rows="2" class="ksg-input mt-1.5" @error('reason') aria-invalid="true" @enderror>{{ old('reason') }}</textarea>
                                    @error('reason')<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
                                    <button class="ksg-btn-danger mt-3">Return prices</button>
                                </form>
                            @endcan
                        </div>
                        @if ($configuration->status === \App\Enums\PricingStatus::PendingApproval && $configuration->configured_by === auth()->id() && ! auth()->user()->can('approve', $configuration))
                            <p class="mt-3 text-xs text-neutral-500">Prices you configured must be approved by another authorised officer.</p>
                        @endif
                    </section>
                @endcanany
            @endif
        </div>

        <aside class="space-y-6">
            <section class="ksg-card p-5" aria-labelledby="details-heading">
                <h2 id="details-heading" class="font-semibold">Pricing configuration</h2>
                <x-dl class="mt-4" cols="" :items="[
                    'Campus' => $configuration->campus->name,
                    'Operational module' => $configuration->module->label(),
                    'Effective start date' => $configuration->effective_from->format('j M Y'),
                    'Effective end date' => $configuration->effective_to?->format('j M Y') ?? 'Until replaced',
                    'Status' => $configuration->status->label(),
                    'Configured by' => $configuration->configurer?->name,
                    'Submitted' => $configuration->submitted_at ? $configuration->submitter?->name.' · '.$configuration->submitted_at->format('j M Y H:i') : null,
                    'Approved by' => $configuration->approved_at ? $configuration->approver?->name.' · '.$configuration->approved_at->format('j M Y H:i') : null,
                    'Activated by' => $configuration->activated_at ? $configuration->activator?->name.' · '.$configuration->activated_at->format('j M Y H:i') : null,
                    'Date created' => $configuration->created_at->format('j M Y H:i'),
                    'Notes' => $configuration->notes,
                ]" />
            </section>
        </aside>
    </div>

    <section class="mt-6 ksg-card" aria-labelledby="history-heading">
        <h2 id="history-heading" class="px-5 py-4 font-semibold">Activity history</h2>
        @include('partials.activity-table', ['entries' => $configuration->activity])
    </section>
@endsection
