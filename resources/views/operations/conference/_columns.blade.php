@if ($head)
    <th>Conference</th><th>Venue</th><th>Dates</th><th class="text-right">Participants</th><th>Stage</th>
@else
    <td class="min-w-48">{{ $record->name }}</td>
    <td>{{ $record->venue ?? '—' }}</td>
    <td class="whitespace-nowrap tabular-nums">{{ $record->start_date?->format('j M') }}{{ $record->end_date && ! $record->end_date->eq($record->start_date) ? ' – '.$record->end_date->format('j M') : '' }}</td>
    <td class="text-right font-semibold tabular-nums">{{ number_format($record->total_participants) }}</td>
    <td><span class="ksg-badge bg-neutral-50 text-neutral-700 ring-neutral-200">{{ ucfirst($record->timeline()) }}</span></td>
@endif
