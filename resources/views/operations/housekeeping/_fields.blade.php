<x-form-section title="Room Information" letter="B" description="Occupied and slept-in rooms are recorded separately.">
    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
        <x-field type="number" name="total_rooms" label="Total rooms available" required :value="$record->total_rooms" help="Full room inventory of the campus.">
            <p class="mt-1 hidden text-xs text-ksg-green" data-sum-note>Calculated from room categories.</p>
        </x-field>
        <x-field type="number" name="rooms_out_of_service" label="Rooms out of service" required :value="$record->rooms_out_of_service" data-max-of="total_rooms" data-max-label="total rooms">
            <p class="mt-1 hidden text-xs text-ksg-green" data-sum-note>Calculated from room categories.</p>
        </x-field>
        <div>
            <span class="ksg-label">Available rooms</span>
            <output name="calc_available" data-calc="diff" data-fields="total_rooms,rooms_out_of_service" class="mt-1.5 block rounded-lg border border-ksg-green/20 bg-ksg-green-50 px-3.5 py-2.5 text-[15px] font-semibold tabular-nums text-ksg-green">0</output>
            <p class="mt-1 text-xs text-neutral-500">Total rooms − out of service.</p>
        </div>
        <x-field type="number" name="rooms_occupied" label="Total rooms occupied" required :value="$record->rooms_occupied" data-max-of="calc_available" data-max-label="available rooms">
            <p class="mt-1 hidden text-xs text-ksg-green" data-sum-note>Calculated from room categories.</p>
        </x-field>
        <x-field type="number" name="rooms_slept_in" label="Total rooms slept in" required :value="$record->rooms_slept_in" data-max-of="rooms_occupied" data-max-label="rooms occupied" help="Occupied rooms in which guests actually slept.">
            <p class="mt-1 hidden text-xs text-ksg-green" data-sum-note>Calculated from room categories.</p>
        </x-field>
        <div>
            <span class="ksg-label">Total vacant rooms</span>
            <output name="calc_vacant" data-calc="diff" data-fields="calc_available,rooms_occupied" class="mt-1.5 block rounded-lg border border-ksg-green/20 bg-ksg-green-50 px-3.5 py-2.5 text-[15px] font-semibold tabular-nums text-ksg-green">0</output>
            <p class="mt-1 text-xs text-neutral-500">Available − occupied.</p>
        </div>
    </div>
    <div class="mt-5 flex flex-wrap items-center gap-3 rounded-xl bg-ksg-cream px-4 py-3">
        <span class="text-sm text-neutral-600">Occupancy rate</span>
        <output data-calc="percent" data-fields="rooms_occupied,calc_available" class="text-2xl font-bold tabular-nums text-ksg-green">0%</output>
        <span class="text-xs text-neutral-500">(occupied ÷ available × 100)</span>
    </div>
</x-form-section>

@if ($categories->isNotEmpty())
    <x-form-section title="Room Categories" letter="C" description="Optional. When filled in, the totals above are calculated from these figures." collapsible :open="$breakdown->isNotEmpty() || $errors->has('rooms.*')">
        <div class="ksg-table-wrap">
            <table class="ksg-table min-w-[36rem]">
                <thead><tr><th>Category</th><th>Total</th><th>Out of service</th><th>Occupied</th><th>Slept in</th></tr></thead>
                <tbody>
                @foreach ($categories as $category)
                    <tr>
                        <td class="font-medium">{{ $category->name }}</td>
                        @foreach (['total_rooms', 'rooms_out_of_service', 'rooms_occupied', 'rooms_slept_in'] as $figure)
                            @php $name = "rooms[{$category->id}][{$figure}]"; $err = $errors->first("rooms.{$category->id}.{$figure}"); @endphp
                            <td>
                                <label class="sr-only" for="r{{ $category->id }}{{ $figure }}">{{ $category->name }} {{ str_replace('_', ' ', $figure) }}</label>
                                <input id="r{{ $category->id }}{{ $figure }}" type="number" min="0" inputmode="numeric" name="{{ $name }}" data-sum-into="{{ $figure }}"
                                       value="{{ old("rooms.{$category->id}.{$figure}", $breakdown->get($category->id)?->{$figure} ?? null) }}"
                                       class="ksg-input w-24 py-2" @if ($err) aria-invalid="true" title="{{ $err }}" @endif>
                                @if ($err)<p class="mt-1 text-xs text-red-700">{{ $err }}</p>@endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </x-form-section>
@endif

<x-form-section title="Additional Information" letter="D" collapsible :open="filled($record->maintenance_issues) || filled($record->incidents) || filled($record->operational_notes) || filled($record->comments)">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-field type="textarea" name="maintenance_issues" label="Maintenance issues" :value="$record->maintenance_issues" />
        <x-field type="textarea" name="incidents" label="Room-related incidents" :value="$record->incidents" />
        <x-field type="textarea" name="operational_notes" label="Special operational notes" :value="$record->operational_notes" />
        <x-field type="textarea" name="comments" label="Additional comments" :value="$record->comments" />
    </div>
</x-form-section>
