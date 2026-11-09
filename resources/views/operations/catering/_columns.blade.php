@if ($head)
    <th class="text-right">Paid</th><th class="text-right">Unpaid</th><th class="text-right">Other</th><th class="text-right">Total fed</th>
@else
    <td class="text-right tabular-nums">{{ number_format($record->paid_staff) }}</td>
    <td class="text-right tabular-nums">{{ number_format($record->unpaid_staff) }}</td>
    <td class="text-right tabular-nums">{{ number_format($record->other_participants) }}</td>
    <td class="text-right font-semibold tabular-nums">{{ number_format($record->total_participants) }}</td>
@endif
