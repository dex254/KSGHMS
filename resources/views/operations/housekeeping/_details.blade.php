<x-form-section title="Room information">
    <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4 xl:grid-cols-8">
        @foreach (['Total rooms' => $record->total_rooms, 'Out of service' => $record->rooms_out_of_service, 'Available' => $record->available_rooms,
                   'Participant rooms' => $record->participant_rooms, 'Staff rooms' => $record->staff_rooms, 'Total occupied' => $record->rooms_occupied,
                   'Vacant' => $record->vacant_rooms] as $label => $value)
            <div class="rounded-xl bg-ksg-cream px-4 py-3"><dt class="text-xs text-neutral-500">{{ $label }}</dt><dd class="mt-1 text-xl font-bold tabular-nums">{{ number_format($value) }}</dd></div>
        @endforeach
        <div class="rounded-xl bg-ksg-green px-4 py-3 text-white"><dt class="text-xs text-white/80">Occupancy</dt><dd class="mt-1 text-xl font-bold tabular-nums">{{ $record->occupancy_rate }}%</dd></div>
    </dl>
    @if ($record->hostelLines->isNotEmpty())
        <h3 class="mt-6 text-sm font-semibold">By hostel</h3>
        <div class="ksg-table-wrap mt-2">
            <table class="ksg-table">
                <thead><tr>
                    <th>Hostel</th><th>Room type and board basis</th><th class="text-right">Participant rooms</th><th class="text-right">Rate (KES)</th>
                    <th class="text-right">Staff rooms</th><th class="text-right">Rate (KES)</th><th class="text-right">Amount (KES)</th>
                </tr></thead>
                <tbody>
                @foreach ($record->hostelLines->groupBy('hostel_id') as $lines)
                    @foreach ($lines as $line)
                        <tr>
                            <td>@if ($loop->first)<span class="font-medium">{{ $line->hostel->name }}</span>@endif</td>
                            <td>{{ $line->category?->name ?? '—' }}@if ($line->boardLabel()) · {{ $line->boardLabel() }}@endif</td>
                            <td class="text-right tabular-nums">{{ number_format($line->participant_rooms) }}</td>
                            <td class="text-right tabular-nums">{{ $line->participant_rate === null ? '—' : number_format((float) $line->participant_rate, 2) }}</td>
                            <td class="text-right tabular-nums">{{ number_format($line->staff_rooms) }}</td>
                            <td class="text-right tabular-nums">{{ $line->staff_rate === null ? '—' : number_format((float) $line->staff_rate, 2) }}</td>
                            <td class="text-right tabular-nums">{{ number_format($line->amount(), 2) }}</td>
                        </tr>
                    @endforeach
                    @if ($lines->count() > 1)
                        <tr class="bg-neutral-50 text-sm">
                            <td class="text-neutral-500" colspan="2">{{ $lines->first()->hostel->name }} total</td>
                            <td class="text-right font-semibold tabular-nums">{{ number_format($lines->sum('participant_rooms')) }}</td><td></td>
                            <td class="text-right font-semibold tabular-nums">{{ number_format($lines->sum('staff_rooms')) }}</td><td></td>
                            <td class="text-right font-semibold tabular-nums">{{ number_format($lines->sum(fn ($l) => $l->amount()), 2) }}</td>
                        </tr>
                    @endif
                @endforeach
                </tbody>
                <tfoot><tr class="font-semibold">
                    <td colspan="2">All hostels</td>
                    <td class="text-right tabular-nums">{{ number_format($record->participant_rooms) }}</td><td></td>
                    <td class="text-right tabular-nums">{{ number_format($record->staff_rooms) }}</td><td></td>
                    <td class="text-right tabular-nums">{{ number_format((float) $record->hostelRevenue(), 2) }}</td>
                </tr></tfoot>
            </table>
        </div>
    @endif
    <x-dl class="mt-6" cols="sm:grid-cols-2" :items="[
        'Maintenance issues' => $record->maintenance_issues, 'Room-related incidents' => $record->incidents,
        'Special operational notes' => $record->operational_notes, 'Additional comments' => $record->comments,
    ]" />
</x-form-section>
