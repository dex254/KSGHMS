<x-form-section title="Room information">
    <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4 xl:grid-cols-7">
        @foreach (['Total rooms' => $record->total_rooms, 'Out of service' => $record->rooms_out_of_service, 'Available' => $record->available_rooms,
                   'Occupied' => $record->rooms_occupied, 'Slept in' => $record->rooms_slept_in, 'Vacant' => $record->vacant_rooms] as $label => $value)
            <div class="rounded-xl bg-ksg-cream px-4 py-3"><dt class="text-xs text-neutral-500">{{ $label }}</dt><dd class="mt-1 text-xl font-bold tabular-nums">{{ number_format($value) }}</dd></div>
        @endforeach
        <div class="rounded-xl bg-ksg-green px-4 py-3 text-white"><dt class="text-xs text-white/80">Occupancy</dt><dd class="mt-1 text-xl font-bold tabular-nums">{{ $record->occupancy_rate }}%</dd></div>
    </dl>
    @if ($record->roomFigures->isNotEmpty())
        <h3 class="mt-6 text-sm font-semibold">By room category</h3>
        <div class="ksg-table-wrap mt-2">
            <table class="ksg-table">
                <thead><tr><th>Category</th><th class="text-right">Total</th><th class="text-right">Out of service</th><th class="text-right">Occupied</th><th class="text-right">Slept in</th></tr></thead>
                <tbody>
                @foreach ($record->roomFigures as $f)
                    <tr><td>{{ $f->category->name }}</td><td class="text-right">{{ $f->total_rooms }}</td><td class="text-right">{{ $f->rooms_out_of_service }}</td><td class="text-right">{{ $f->rooms_occupied }}</td><td class="text-right">{{ $f->rooms_slept_in }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    <x-dl class="mt-6" cols="sm:grid-cols-2" :items="[
        'Responsible housekeeper' => $record->housekeeper?->name, 'Maintenance issues' => $record->maintenance_issues,
        'Room-related incidents' => $record->incidents, 'Special operational notes' => $record->operational_notes, 'Additional comments' => $record->comments,
    ]" />
</x-form-section>
