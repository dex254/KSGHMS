@php $t = $section['totals']; $tl = $section['timeline']; @endphp
<div class="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-8">
    <x-stat label="Total conferences" :value="$t['conferences']" />
    <x-stat label="Upcoming" :value="$tl['upcoming'] ?? 0" />
    <x-stat label="Ongoing" :value="$tl['ongoing'] ?? 0" tone="amber" />
    <x-stat label="Completed" :value="$tl['completed'] ?? 0" tone="green" />
    <x-stat label="Total participants" :value="$t['total_participants']" />
    <x-stat label="KSG participants" :value="$t['ksg_participants']" />
    <x-stat label="External participants" :value="$t['external_participants']" />
    <x-stat label="Venues utilised" :value="count($section['venues'])" />
</div>
<div class="mt-4 grid gap-4 lg:grid-cols-3">
    <x-chart id="chart-cnf-trend" class="lg:col-span-2" title="Conference participants" :config="[
        'type' => 'bar', 'stacked' => true, 'labels' => collect($section['by_bucket'])->pluck('label')->values(),
        'datasets' => [
            ['label' => 'KSG participants', 'data' => collect($section['by_bucket'])->pluck('ksg_participants')->values()],
            ['label' => 'External participants', 'data' => collect($section['by_bucket'])->pluck('external_participants')->values()],
        ],
    ]" height="h-64" />
    <div class="ksg-card p-5">
        <h3 class="text-sm font-semibold">Venues utilised</h3>
        <ul class="mt-3 space-y-2 text-sm">
            @forelse ($section['venues'] as $venue => $count)
                <li class="flex justify-between"><span>{{ $venue }}</span><span class="tabular-nums text-neutral-600">{{ $count }}</span></li>
            @empty
                <li class="text-neutral-500">No conferences in this period.</li>
            @endforelse
        </ul>
    </div>
</div>
