@if ($head)
    <th class="text-right">Available</th><th class="text-right">Participants</th><th class="text-right">Staff</th><th class="text-right">Occupied</th><th class="text-right">Vacant</th><th class="text-right">Occupancy</th>
@else
    <td class="text-right tabular-nums">{{ number_format($record->available_rooms) }}</td>
    <td class="text-right tabular-nums">{{ number_format($record->participant_rooms) }}</td>
    <td class="text-right tabular-nums">{{ number_format($record->staff_rooms) }}</td>
    <td class="text-right tabular-nums">{{ number_format($record->rooms_occupied) }}</td>
    <td class="text-right tabular-nums">{{ number_format($record->vacant_rooms) }}</td>
    <td class="text-right font-semibold tabular-nums">{{ $record->occupancy_rate }}%</td>
@endif
