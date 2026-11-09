{{-- Activity history from the audit trail (actual users and timestamps). --}}
@php $showRecord = $showRecord ?? false; @endphp
@if ($entries->isEmpty())
    <x-empty title="No activity recorded yet" class="border-t border-neutral-100 py-8" />
@else
    <div class="ksg-table-wrap border-t border-neutral-100">
        <table class="ksg-table">
            <thead><tr><th>Date and time</th><th>User</th><th>Activity</th>@if ($showRecord)<th>Record</th>@endif</tr></thead>
            <tbody>
            @foreach ($entries as $entry)
                <tr>
                    <td class="whitespace-nowrap tabular-nums text-neutral-600">{{ $entry->created_at->format('j M Y, H:i') }}</td>
                    <td class="whitespace-nowrap font-medium">{{ $entry->staff_name }}</td>
                    <td>
                        {{ $entry->description ?? \Illuminate\Support\Str::headline($entry->action) }}
                        @if ($entry->context['reason'] ?? $entry->context['note'] ?? $entry->context['notes'] ?? null)
                            <span class="block text-xs text-neutral-500">“{{ $entry->context['reason'] ?? $entry->context['note'] ?? $entry->context['notes'] }}”</span>
                        @endif
                        @if ($entry->new_values && ! $showRecord && in_array($entry->action, ['updated', 'amended', 'status_updated'], true))
                            <span class="mt-1 block text-xs text-neutral-500">
                                @foreach ($entry->new_values as $field => $new)
                                    <span class="mr-3 inline-block">{{ \Illuminate\Support\Str::headline($field) }}: <s class="text-neutral-400">{{ is_array($entry->old_values[$field] ?? null) ? json_encode($entry->old_values[$field]) : ($entry->old_values[$field] ?? '—') }}</s> → {{ is_array($new) ? json_encode($new) : ($new ?? '—') }}</span>
                                @endforeach
                            </span>
                        @endif
                    </td>
                    @if ($showRecord)
                        <td class="whitespace-nowrap text-neutral-600">{{ $entry->record_reference ?? '—' }}</td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
