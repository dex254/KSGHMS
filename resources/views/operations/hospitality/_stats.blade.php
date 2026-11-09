@php $t = $section['totals']; @endphp
<div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
    <x-stat label="Hospitality services" :value="$t['services']" />
    <x-stat label="Total beneficiaries" :value="$t['total_beneficiaries']" />
    <x-stat label="Guests served" :value="$t['guests_served']" />
    <x-stat label="KSG staff served" :value="$t['ksg_staff_served']" />
    <x-stat label="External guests" :value="$t['external_guests_served']" />
</div>
<div class="mt-4 grid gap-4 lg:grid-cols-3">
    <x-chart id="chart-hsp-trend" class="lg:col-span-2" title="Beneficiaries served" :config="[
        'type' => 'bar', 'stacked' => true, 'labels' => collect($section['by_bucket'])->pluck('label')->values(),
        'datasets' => [
            ['label' => 'Guests', 'data' => collect($section['by_bucket'])->pluck('guests_served')->values()],
            ['label' => 'KSG staff', 'data' => collect($section['by_bucket'])->pluck('ksg_staff_served')->values()],
            ['label' => 'External guests', 'data' => collect($section['by_bucket'])->pluck('external_guests_served')->values()],
        ],
    ]" height="h-64" />
    <div class="ksg-card p-5">
        <h3 class="text-sm font-semibold">Services by category</h3>
        <ul class="mt-3 space-y-2 text-sm">
            @forelse ($section['by_category'] as $name => $row)
                <li class="flex justify-between gap-2"><span>{{ $name }}</span><span class="tabular-nums text-neutral-600">{{ $row['services'] }} · {{ number_format($row['total_beneficiaries']) }} served</span></li>
            @empty
                <li class="text-neutral-500">No services in this period.</li>
            @endforelse
        </ul>
    </div>
</div>
