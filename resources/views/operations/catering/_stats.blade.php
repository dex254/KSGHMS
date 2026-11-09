@php $t = $section['totals']; @endphp
<div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
    <x-stat label="Total participants fed" :value="$t['total_participants']" :hint="$section['averages']['total_participants_per_day'].' per reporting day'" />
    <x-stat label="Paid KSG staff" :value="$t['paid_staff']" />
    <x-stat label="Unpaid KSG staff" :value="$t['unpaid_staff']" />
    <x-stat label="Total KSG staff" :value="$t['total_staff']" />
    <x-stat label="Other participants" :value="$t['other_participants']" />
    <x-stat label="Reports submitted" :value="$section['count']" />
</div>
<div class="mt-4">
    <x-chart id="chart-catering-trend" title="Participants fed" :config="[
        'type' => 'bar', 'stacked' => true, 'labels' => collect($section['by_bucket'])->pluck('label')->values(),
        'datasets' => [
            ['label' => 'Paid KSG staff', 'data' => collect($section['by_bucket'])->pluck('paid_staff')->values()],
            ['label' => 'Unpaid KSG staff', 'data' => collect($section['by_bucket'])->pluck('unpaid_staff')->values()],
            ['label' => 'Other participants', 'data' => collect($section['by_bucket'])->pluck('other_participants')->values()],
        ],
    ]" height="h-64" />
</div>
