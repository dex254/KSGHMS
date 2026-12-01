@extends('layouts.app')
@section('title', 'Pricing history')
@section('breadcrumbs')
    <x-crumb :href="route('pricing.index')">Pricing Settings</x-crumb>
    <x-crumb>History</x-crumb>
@endsection
@section('content')
    <x-page-header title="Pricing history" subtitle="Every price list configured for every campus, including previous and replaced prices." />

    <form method="GET" action="{{ route('pricing.history') }}" class="ksg-card mb-6 flex flex-wrap items-end gap-3 p-4">
        <div class="w-full sm:w-52">
            <label class="ksg-label text-xs" for="h_campus">Campus</label>
            <select id="h_campus" name="campus_id" class="ksg-input mt-1 py-2">
                <option value="">All campuses</option>
                @foreach ($campuses as $campus)<option value="{{ $campus->id }}" @selected(request()->integer('campus_id') === $campus->id)>{{ $campus->name }}</option>@endforeach
            </select>
        </div>
        <div class="w-full sm:w-44">
            <label class="ksg-label text-xs" for="h_module">Module</label>
            <select id="h_module" name="module" class="ksg-input mt-1 py-2">
                <option value="">All modules</option>
                @foreach (\App\Enums\OperationalModule::options() as $value => $label)<option value="{{ $value }}" @selected(request('module') === $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="w-full sm:w-44">
            <label class="ksg-label text-xs" for="h_status">Status</label>
            <select id="h_status" name="status" class="ksg-input mt-1 py-2">
                <option value="">All statuses</option>
                @foreach (\App\Enums\PricingStatus::options() as $value => $label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <button class="ksg-btn-primary">Apply</button>
    </form>

    <section class="ksg-card">
        @if ($configurations->isEmpty())
            <x-empty title="No price lists match these filters" />
        @else
            <div class="ksg-table-wrap">
                <table class="ksg-table">
                    <thead><tr><th>Reference</th><th>Campus</th><th>Module</th><th>Effective</th><th>Status</th><th>Configured by</th><th>Approved by</th><th>Created</th></tr></thead>
                    <tbody>
                    @foreach ($configurations as $c)
                        <tr>
                            <td><a href="{{ $c->url() }}" class="ksg-link">{{ $c->reference }}</a></td>
                            <td>{{ $c->campus->name }}</td>
                            <td>{{ $c->module->label() }}</td>
                            <td class="text-sm">{{ $c->periodLabel() }}</td>
                            <td><span class="ksg-badge {{ $c->phaseBadge() }}">{{ $c->phase() }}</span></td>
                            <td class="text-sm">{{ $c->configurer?->name }}</td>
                            <td class="text-sm">{{ $c->approver?->name ?? '—' }}</td>
                            <td class="text-sm text-neutral-500">{{ $c->created_at->format('j M Y H:i') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-neutral-100 px-5 py-3">{{ $configurations->links() }}</div>
        @endif
    </section>
@endsection
