@if ($head)
    <th>Service</th><th class="text-right">Guests</th><th class="text-right">KSG staff</th><th class="text-right">External</th><th class="text-right">Total</th>
@else
    <td>{{ $record->category?->name ?? $record->service_type ?? '—' }}</td>
    <td class="text-right tabular-nums">{{ number_format($record->guests_served) }}</td>
    <td class="text-right tabular-nums">{{ number_format($record->ksg_staff_served) }}</td>
    <td class="text-right tabular-nums">{{ number_format($record->external_guests_served) }}</td>
    <td class="text-right font-semibold tabular-nums">{{ number_format($record->total_beneficiaries) }}</td>
@endif
