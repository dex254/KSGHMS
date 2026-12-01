<section class="space-y-4" aria-labelledby="sec-comparison">
    <h2 id="sec-comparison" class="text-lg font-semibold">Campus comparison</h2>
    <div class="grid gap-4 lg:grid-cols-2">
        <x-chart id="cmp-compliance" :config="$charts['compliance']" title="Reporting compliance" hint="Click a campus for details" />
        <x-chart id="cmp-catering" :config="$charts['catering']" title="Catering figures" />
        <x-chart id="cmp-occupancy" :config="$charts['occupancy']" title="Housekeeping occupancy" />
        <x-chart id="cmp-rooms" :config="$charts['rooms']" title="Room utilisation" />
        <x-chart id="cmp-hospitality" :config="$charts['hospitality']" title="Hospitality services and guests" />
        <x-chart id="cmp-conferences" :config="$charts['conferences']" title="Conferences and participants" />
    </div>
    <div class="ksg-card">
        <div class="ksg-table-wrap">
            <table class="ksg-table">
                <thead><tr><th>Campus</th><th class="text-right">Compliance</th><th class="text-right">Missing</th><th class="text-right">Fed</th><th class="text-right">Paid</th><th class="text-right">Unpaid</th>
                    <th class="text-right">Occupied</th><th class="text-right">Participant rooms</th><th class="text-right">Staff rooms</th><th class="text-right">Occupancy</th><th class="text-right">Hosp. services</th><th class="text-right">Hosp. guests</th><th class="text-right">Conferences</th><th class="text-right">Participants</th>
                    <th class="text-right">Catering cost (KES)</th><th class="text-right">Accommodation revenue (KES)</th><th class="text-right">Hospitality cost (KES)</th><th class="text-right">Conference revenue (KES)</th></tr></thead>
                <tbody>
                @foreach ($report['comparison'] as $r)
                    <tr>
                        <td class="whitespace-nowrap"><a class="ksg-link" href="{{ route('campuses.show', $r['campus_id']) }}">{{ $r['campus'] }}</a></td>
                        <td class="text-right">{{ $r['compliance'] === null ? 'n/a' : $r['compliance'].'%' }}</td><td class="text-right">{{ $r['missing'] }}</td>
                        <td class="text-right tabular-nums">{{ number_format($r['participants_fed']) }}</td><td class="text-right tabular-nums">{{ number_format($r['paid_staff']) }}</td><td class="text-right tabular-nums">{{ number_format($r['unpaid_staff']) }}</td>
                        <td class="text-right tabular-nums">{{ number_format($r['rooms_occupied']) }}</td><td class="text-right tabular-nums">{{ number_format($r['participant_rooms']) }}</td><td class="text-right tabular-nums">{{ number_format($r['staff_rooms']) }}</td><td class="text-right">{{ $r['occupancy_rate'] }}%</td>
                        <td class="text-right">{{ $r['hospitality_services'] }}</td><td class="text-right tabular-nums">{{ number_format($r['hospitality_guests']) }}</td><td class="text-right">{{ $r['conferences'] }}</td><td class="text-right tabular-nums">{{ number_format($r['conference_participants']) }}</td>
                        @foreach (['catering_cost', 'accommodation_revenue', 'hospitality_cost', 'conference_revenue'] as $amount)<td class="text-right tabular-nums">{{ number_format($r[$amount], 2) }}</td>@endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>
