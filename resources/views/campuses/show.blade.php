@extends('layouts.app')
@section('title', $campus->name)
@section('breadcrumbs')
    @if (auth()->user()->can('campuses.view-all'))<x-crumb :href="route('campuses.overview')">Campuses</x-crumb>@endif
    <x-crumb>{{ $campus->name }}</x-crumb>
@endsection
@section('content')
    <x-page-header :eyebrow="$campus->code" :title="$campus->name" :subtitle="$campus->location">
        <x-slot:actions>
            @unless ($campus->is_active)<span class="ksg-badge bg-neutral-100 text-neutral-600 ring-neutral-300">Inactive since {{ $campus->deactivated_at?->format('j M Y') }}</span>@endunless
            @if ($canReport)
                <a href="{{ route('reports.show', ['type' => 'campus', 'campus_ids' => [$campus->id], 'period' => 'this_month']) }}" class="ksg-btn-secondary">Campus report</a>
            @endif
            @if ($canManage)<a href="{{ route('admin.campuses.edit', $campus) }}" class="ksg-btn-primary">Edit campus</a>@endif
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <section class="ksg-card p-5">
                <h2 class="font-semibold">Last 7 days</h2>
                @include('reports._compliance-grid', ['compliance' => $compliance, 'campus' => $campus])
            </section>
            <section class="ksg-card">
                <h2 class="px-5 py-4 font-semibold">Recent records</h2>
                @if ($recent->isEmpty())
                    <x-empty title="No records yet" class="border-t border-neutral-100" />
                @else
                    <div class="ksg-table-wrap border-t border-neutral-100">
                        <table class="ksg-table">
                            <thead><tr><th>Reference</th><th>Module</th><th>Date</th><th>Status</th><th>Submitted by</th></tr></thead>
                            <tbody>
                            @foreach ($recent as $r)
                                <tr><td><a class="ksg-link" href="{{ $r->url() }}">{{ $r->reference }}</a></td><td>{{ $r->module()->label() }}</td><td class="whitespace-nowrap">{{ $r->reporting_date->format('j M Y') }}</td>
                                    <td><x-status-badge :status="$r->status" :locked="$r->isLocked()" :late="$r->is_late" /></td><td>{{ $r->submitter?->name ?? '—' }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
            <section class="ksg-card">
                <h2 class="px-5 py-4 font-semibold">Campus activity</h2>
                @include('partials.activity-table', ['entries' => $activity, 'showRecord' => true])
            </section>
        </div>
        <aside class="space-y-6">
            <section class="ksg-card p-5">
                <h2 class="font-semibold">Campus details</h2>
                <x-dl class="mt-4" cols="grid-cols-1" :items="[
                    'Campus code' => $campus->code, 'Location' => $campus->location, 'Description' => $campus->description,
                    'Campus administrator' => $campus->administrator?->name, 'Assigned housekeeper' => $campus->housekeeper?->name,
                    'Contact email' => $campus->contact_email, 'Contact telephone' => $campus->contact_phone,
                    'Status' => $campus->is_active ? 'Active' : 'Inactive', 'Date created' => $campus->created_at?->format('j M Y'),
                ]" />
            </section>
            <section class="ksg-card p-5">
                <h2 class="font-semibold">Reporting requirements</h2>
                <ul class="mt-3 space-y-2 text-sm">
                    @foreach ($campus->reportingRequirements as $req)
                        <li class="flex justify-between"><span>{{ $req->module->label() }}</span><span class="text-neutral-600">{{ $req->is_required ? 'Required '.($req->frequency === 'weekdays' ? 'on weekdays' : 'daily') : 'Optional' }}</span></li>
                    @endforeach
                </ul>
            </section>
            <section class="ksg-card p-5">
                <h2 class="font-semibold">Assigned staff ({{ $campus->users->count() }})</h2>
                <ul class="mt-3 divide-y divide-neutral-100 text-sm">
                    @forelse ($campus->users as $u)
                        <li class="py-2"><span class="font-medium">{{ $u->name }}</span>@if ($u->pivot->is_primary)<span class="ml-1 text-xs text-ksg-green">primary</span>@endif<span class="block text-xs text-neutral-500">{{ $u->roles->pluck('name')->join(', ') ?: 'No system role' }}</span></li>
                    @empty
                        <li class="py-2 text-neutral-500">No staff assigned.</li>
                    @endforelse
                </ul>
            </section>
        </aside>
    </div>
@endsection
