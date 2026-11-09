@php $t = $section['totals']; @endphp
<div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-7">
    <x-stat label="Total rooms (room-nights)" :value="$t['total_rooms']" />
    <x-stat label="Rooms occupied" :value="$t['rooms_occupied']" />
    <x-stat label="Rooms slept in" :value="$t['rooms_slept_in']" />
    <x-stat label="Vacant rooms" :value="$t['vacant_rooms']" />
    <x-stat label="Out of service" :value="$t['rooms_out_of_service']" />
    <x-stat label="Occupancy" :value="$t['occupancy_rate'].'%'" />
    <x-stat label="Reports submitted" :value="$section['count']" />
</div>
<div class="mt-4 grid gap-4 lg:grid-cols-2">
    <x-chart id="chart-hk-occupancy" title="Occupancy trend (%)" :config="[
        'type' => 'line', 'percent' => true, 'labels' => collect($section['by_bucket'])->pluck('label')->values(),
        'datasets' => [['label' => 'Occupancy %', 'data' => collect($section['by_bucket'])->pluck('occupancy_rate')->values()]],
    ]" height="h-64" />
    <x-chart id="chart-hk-rooms" title="Room utilisation" :config="[
        'type' => 'bar', 'labels' => collect($section['by_bucket'])->pluck('label')->values(),
        'datasets' => [
            ['label' => 'Occupied', 'data' => collect($section['by_bucket'])->pluck('rooms_occupied')->values()],
            ['label' => 'Slept in', 'data' => collect($section['by_bucket'])->pluck('rooms_slept_in')->values()],
            ['label' => 'Vacant', 'data' => collect($section['by_bucket'])->pluck('vacant_rooms')->values()],
        ],
    ]" height="h-64" />
</div>
