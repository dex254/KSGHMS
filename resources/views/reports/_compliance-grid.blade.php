{{-- Compact day-by-module compliance grid for a single campus. --}}
<div class="ksg-table-wrap mt-3">
    <table class="text-xs">
        <thead><tr><th class="px-2 py-1 text-left font-medium text-neutral-500">Module</th>
            @foreach ($compliance['days'] as $d)<th class="px-1 py-1 text-center font-medium text-neutral-500">{{ $d->format('D') }}<br>{{ $d->format('j') }}</th>@endforeach
            <th class="px-2 py-1 text-right font-medium text-neutral-500">Compliance</th></tr></thead>
        <tbody>
        @foreach ($compliance['modules'] as $m)
            @php $cells = $compliance['cells'][$campus->id][$m->value] ?? []; $s = $compliance['by_campus_module'][$campus->id][$m->value] ?? null; @endphp
            <tr>
                <td class="whitespace-nowrap px-2 py-1 text-sm">{{ $m->label() }}</td>
                @foreach ($cells as $date => $status)
                    <td class="p-0.5"><span class="flex h-7 w-7 items-center justify-center rounded ksg-cell-{{ $status->indicator() }}" title="{{ $date }}: {{ $status->label() }}">{{ $status->short() }}</span></td>
                @endforeach
                <td class="px-2 text-right text-sm">{{ ! $s || $s['required'] === 0 ? 'Not required' : $s['percentage'].'%' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <p class="mt-2 text-[11px] text-neutral-500">S submitted · L late · K locked · A amended · I incomplete · M missing · · not yet due · – not applicable</p>
</div>
