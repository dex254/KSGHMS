@extends('layouts.app')
@section('title', 'My Dashboard')
@section('content')
    <x-page-header :eyebrow="$resolved->roleCentre->name" :title="'Welcome, '.$user->name"
                   :subtitle="($campuses->pluck('name')->join(', ') ?: 'No campus assigned').' · '.now()->format('l j F Y')" />

    @if ($campuses->isEmpty())
        <div class="ksg-card mb-6 border-amber-300 bg-amber-50 px-5 py-4 text-sm text-amber-900">
            You are not assigned to a campus yet, so you cannot enter operational records. Please ask the system administrator to assign your campus.
        </div>
    @endif

    <section class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6" aria-label="Summary">
        <x-stat label="Pending today" :value="count($pending)" :tone="count($pending) ? 'amber' : 'green'" />
        <x-stat label="Completed this month" :value="$stats['completed']" :href="route('submissions.history')" />
        <x-stat label="My drafts" :value="$stats['drafts']" :href="route('submissions.drafts')" />
        <x-stat label="Missing (last 7 days)" :value="$stats['missing']" :tone="$stats['missing'] ? 'red' : 'green'" />
        <x-stat label="Locked this month" :value="$stats['locked']" />
        <x-stat label="Open corrections" :value="$stats['corrections']" :href="$resolved->hasModule('corrections') ? route('corrections.index') : null" />
    </section>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <section class="ksg-card lg:col-span-2" aria-labelledby="pending-heading">
            <div class="px-5 py-4">
                <h2 id="pending-heading" class="font-semibold">Today's forms</h2>
                <p class="text-sm text-neutral-500">Required daily submissions for {{ today()->format('j F Y') }}.</p>
            </div>
            @forelse ($pending as $item)
                <div class="flex flex-col gap-2 border-t border-neutral-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="font-medium">{{ $item['module']->label() }} <span class="text-neutral-500">· {{ $item['campus']->name }}</span></p>
                        <p class="text-xs text-neutral-500">{{ $item['status']->label() }}</p>
                    </div>
                    <a href="{{ route($item['module']->routePrefix().'.create', ['campus_id' => $item['campus']->id]) }}" class="ksg-btn-primary">Open form</a>
                </div>
            @empty
                <x-empty title="All required forms for today are submitted" message="Thank you. New forms will appear here tomorrow." class="border-t border-neutral-100" />
            @endforelse

            <div class="grid gap-px border-t border-neutral-100 bg-neutral-100 sm:grid-cols-4">
                @php
                    $catering = $today['catering']->firstWhere('status', '!=', \App\Enums\RecordStatus::Draft);
                    $hk = $today['housekeeping']->firstWhere('status', '!=', \App\Enums\RecordStatus::Draft);
                @endphp
                <div class="bg-white px-5 py-4"><p class="text-xs text-neutral-500">Fed today</p><p class="text-lg font-semibold tabular-nums">{{ number_format($today['catering']->sum('total_participants')) }}</p></div>
                <div class="bg-white px-5 py-4"><p class="text-xs text-neutral-500">Rooms occupied</p><p class="text-lg font-semibold tabular-nums">{{ number_format($today['housekeeping']->sum('rooms_occupied')) }}</p></div>
                <div class="bg-white px-5 py-4"><p class="text-xs text-neutral-500">Hospitality services</p><p class="text-lg font-semibold tabular-nums">{{ $today['hospitality'] }}</p></div>
                <div class="bg-white px-5 py-4"><p class="text-xs text-neutral-500">Ongoing conferences</p><p class="text-lg font-semibold tabular-nums">{{ $today['conferences'] }}</p></div>
            </div>
        </section>

        <section class="ksg-card" aria-labelledby="missing-heading">
            <div class="px-5 py-4">
                <h2 id="missing-heading" class="font-semibold">Missing submissions</h2>
                <p class="text-sm text-neutral-500">Required reports from the last 7 days.</p>
            </div>
            @forelse (collect($missing)->take(8) as $item)
                <div class="flex items-center justify-between gap-3 border-t border-neutral-100 px-5 py-2.5 text-sm">
                    <span><x-compliance-dot :indicator="$item['status']->indicator()" /> {{ $item['module']->label() }} · {{ \Illuminate\Support\Carbon::parse($item['date'])->format('D j M') }}</span>
                    <a class="ksg-link text-xs" href="{{ route($item['module']->routePrefix().'.create', ['campus_id' => $item['campus']->id, 'date' => $item['date']]) }}">Enter</a>
                </div>
            @empty
                <x-empty title="No missing submissions" class="border-t border-neutral-100 py-8" />
            @endforelse
        </section>
    </div>

    <section class="mt-6 ksg-card" aria-labelledby="activity-heading">
        <div class="flex items-center justify-between px-5 py-4">
            <h2 id="activity-heading" class="font-semibold">Recent campus activity</h2>
            <a href="{{ route('submissions.index') }}" class="ksg-link text-sm">All submissions</a>
        </div>
        @include('partials.activity-table', ['entries' => $activity, 'showRecord' => true])
    </section>
@endsection
