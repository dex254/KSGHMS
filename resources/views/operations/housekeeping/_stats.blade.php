@php $t = $section['totals']; @endphp
<div class="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-8">
    <x-stat label="Total rooms (room-nights)" :value="$t['total_rooms']" />
    <x-stat label="Rooms occupied" :value="$t['rooms_occupied']" />
    <x-stat label="Participant rooms" :value="$t['participant_rooms']" />
    <x-stat label="Staff rooms" :value="$t['staff_rooms']" />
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
            ['label' => 'Participants', 'data' => collect($section['by_bucket'])->pluck('participant_rooms')->values()],
            ['label' => 'Staff', 'data' => collect($section['by_bucket'])->pluck('staff_rooms')->values()],
            ['label' => 'Vacant', 'data' => collect($section['by_bucket'])->pluck('vacant_rooms')->values()],
        ],
    ]" height="h-64" />
</div>
