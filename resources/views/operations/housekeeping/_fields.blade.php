@php
    // Hostels of every campus the form can be filed for; only the selected campus's hostels are enabled.
    $boards = \App\Services\Pricing\PriceCatalogue::BOARDS;
    $staffBasis = \App\Services\Pricing\PriceCatalogue::STAFF_RATE;
    $hasOld = session()->hasOldInput();
    $oldHostels = $hasOld ? (array) old('hostels', []) : [];
    $selectedCampusId = (int) old('campus_id', $record->campus_id);
    $panelCampuses = $record->exists ? collect([$record->campus]) : $campuses;

    // Room type × board basis options of a hostel, with the campus rates.
    $packagesFor = function (array $categories, array $rates) use ($boards, $staffBasis): array {
        $options = [];
        foreach ($categories as $categoryId => $categoryName) {
            foreach ($boards as $board => $boardLabel) {
                $rate = $rates[$categoryId][$board] ?? null;
                $options[] = [
                    'value' => $categoryId.':'.$board,
                    'label' => $categoryName.' · '.$boardLabel.' · '.($rate === null ? 'no rate set' : 'KES '.number_format($rate)),
                    'rate' => $rate,
                    'staff_rate' => $rates[$categoryId][$staffBasis] ?? null,
                ];
            }
        }

        return $options;
    };
    $savedLine = fn ($l) => ['package' => $l->category_id && $l->board_basis ? $l->category_id.':'.$l->board_basis : null,
        'participant_rooms' => $l->participant_rooms, 'staff_rooms' => $l->staff_rooms];

    $panels = $panelCampuses->mapWithKeys(function ($c) use ($hostels, $hostelLines, $hasOld, $oldHostels, $selectedCampusId, $roomRates, $roomCategories, $packagesFor, $savedLine) {
        $rates = $roomRates[$c->id] ?? [];
        $entries = collect($hostels->get($c->id, []))->map(fn ($h) => [
            'key' => (string) $h->id,
            'name' => $h->name,
            'isNew' => false,
            'categoryNames' => $h->categories->pluck('name')->join(', '),
            'packages' => $packagesFor($h->categories->pluck('name', 'id')->all(), $rates),
            'lines' => $hasOld
                ? array_filter((array) ($oldHostels[$h->id]['lines'] ?? []), 'is_array')
                : $hostelLines->get($h->id, collect())->map($savedLine)->values()->all(),
        ])->values();

        if ($hasOld && $c->id === $selectedCampusId) {
            foreach ($oldHostels as $key => $h) {
                if (str_starts_with((string) $key, 'new_') && is_array($h)) {
                    $categoryId = (int) ($h['category_id'] ?? 0);
                    $category = $roomCategories->only([$categoryId])->all();
                    $entries->push(['key' => (string) $key, 'name' => (string) ($h['name'] ?? ''), 'isNew' => true, 'categoryId' => $categoryId ?: null,
                        'categoryNames' => implode(', ', $category), 'packages' => $packagesFor($category, $rates),
                        'lines' => array_filter((array) ($h['lines'] ?? []), 'is_array')]);
                }
            }
        }

        return [$c->id => ['campus' => $c, 'entries' => $entries, 'rates' => $rates]];
    });
@endphp

<x-form-section title="Hostels" letter="B"
                description="Enter the rooms occupied in each hostel today. Add a package line for each room type and board basis, for example 5 rooms on half board and 8 rooms on bed and breakfast. Rates come from the campus price list.">
    @foreach ($panels as $campusId => $panel)
        @php $active = $panels->count() === 1 || $campusId === $selectedCampusId; @endphp
        <fieldset data-hostel-campus="{{ $campusId }}" data-room-rates='@json((object) $panel['rates'])' @disabled(! $active) @class(['space-y-4', 'hidden' => ! $active])>
            <legend class="sr-only">Hostels at {{ $panel['campus']->name }}</legend>
            @if ($panel['rates'] === [])
                <p class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
                    {{ $panel['campus']->name }} has no approved room rates for this date yet. You can save a draft; it can be submitted once the pricing officer activates the room rates.
                </p>
            @endif
            <div class="space-y-4" data-hostel-list>
                @foreach ($panel['entries'] as $entry)
                    @include('operations.housekeeping._hostel', $entry)
                @endforeach
            </div>
            @if ($panel['entries']->isEmpty())
                <p class="rounded-xl bg-neutral-50 px-4 py-3 text-sm text-neutral-600" data-no-hostels>No hostels are recorded for {{ $panel['campus']->name }} yet. Add the first one below.</p>
            @endif
            <div class="rounded-xl border border-dashed border-neutral-300 p-4">
                <div class="flex flex-wrap items-end gap-3">
                    <div class="w-full sm:w-72">
                        <label for="new_hostel_{{ $campusId }}" class="ksg-label">Add a hostel</label>
                        <input id="new_hostel_{{ $campusId }}" type="text" maxlength="120" class="ksg-input mt-1.5" placeholder="e.g. Wamalwa Hostel" data-new-hostel-name>
                    </div>
                    <div class="w-full sm:w-72">
                        <label for="new_hostel_category_{{ $campusId }}" class="ksg-label">Room category</label>
                        <select id="new_hostel_category_{{ $campusId }}" class="ksg-input mt-1.5" data-new-hostel-category>
                            <option value="">Choose…</option>
                            @foreach ($roomCategories as $categoryId => $categoryName)
                                <option value="{{ $categoryId }}">{{ $categoryName }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="button" class="ksg-btn-secondary" data-add-hostel>Add hostel</button>
                </div>
                <p class="mt-2 text-xs text-neutral-500">The name and room category are kept for future reports once saved. Only an administrator can change them.</p>
                <p class="mt-1 hidden text-xs font-medium text-amber-700" data-add-hostel-warning></p>
            </div>
        </fieldset>
    @endforeach

    <template data-hostel-template>
        @include('operations.housekeeping._hostel', ['key' => '__KEY__', 'name' => '', 'isNew' => true, 'categoryId' => null, 'categoryNames' => '', 'packages' => [], 'lines' => []])
    </template>
    <script type="application/json" data-room-meta>@json(['categories' => (object) $roomCategories->all(), 'boards' => $boards, 'staff' => $staffBasis])</script>
</x-form-section>

<x-form-section title="Room Totals" letter="C" description="Rooms occupied are added up automatically from the hostels above.">
    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
        <x-field type="number" name="total_rooms" label="Total rooms available" required :value="$record->total_rooms" help="Full room inventory of the campus." />
        <x-field type="number" name="rooms_out_of_service" label="Rooms out of service" required :value="$record->rooms_out_of_service" data-max-of="total_rooms" data-max-label="total rooms" />
        <div>
            <span class="ksg-label">Available rooms</span>
            <output name="calc_available" data-calc="diff" data-fields="total_rooms,rooms_out_of_service" class="mt-1.5 block rounded-lg border border-ksg-green/20 bg-ksg-green-50 px-3.5 py-2.5 text-[15px] font-semibold tabular-nums text-ksg-green">0</output>
            <p class="mt-1 text-xs text-neutral-500">Total rooms − out of service.</p>
        </div>
        @foreach (['participant_rooms' => 'Rooms occupied by participants', 'staff_rooms' => 'Rooms occupied by staff'] as $field => $label)
            <div>
                <span class="ksg-label">{{ $label }}</span>
                <output name="{{ $field }}" data-value="{{ (int) $record->{$field} }}" class="mt-1.5 block rounded-lg border border-ksg-green/20 bg-ksg-green-50 px-3.5 py-2.5 text-[15px] font-semibold tabular-nums text-ksg-green">{{ number_format((int) $record->{$field}) }}</output>
                <p class="mt-1 text-xs text-neutral-500">Sum of all hostels.</p>
            </div>
        @endforeach
        <div>
            <span class="ksg-label">Total rooms occupied</span>
            <output name="rooms_occupied" data-value="{{ (int) $record->rooms_occupied }}" class="mt-1.5 block rounded-lg border border-ksg-green/20 bg-ksg-green-50 px-3.5 py-2.5 text-[15px] font-semibold tabular-nums text-ksg-green">{{ number_format((int) $record->rooms_occupied) }}</output>
            @error('rooms_occupied')
                <p class="mt-1 text-xs font-medium text-red-700">{{ $message }}</p>
            @else
                <p class="mt-1 text-xs text-neutral-500">Participants + staff.</p>
            @enderror
            <p class="mt-1 hidden text-xs font-medium text-amber-700" data-occupied-warning></p>
        </div>
        <div>
            <span class="ksg-label">Total vacant rooms</span>
            <output name="calc_vacant" data-calc="diff" data-fields="calc_available,rooms_occupied" class="mt-1.5 block rounded-lg border border-ksg-green/20 bg-ksg-green-50 px-3.5 py-2.5 text-[15px] font-semibold tabular-nums text-ksg-green">0</output>
            <p class="mt-1 text-xs text-neutral-500">Available − occupied.</p>
        </div>
    </div>
    <div class="mt-5 grid gap-3 sm:grid-cols-2">
        <div class="flex flex-wrap items-center gap-3 rounded-xl bg-ksg-cream px-4 py-3">
            <span class="text-sm text-neutral-600">Occupancy rate</span>
            <output data-calc="percent" data-fields="rooms_occupied,calc_available" class="text-2xl font-bold tabular-nums text-ksg-green">0%</output>
            <span class="text-xs text-neutral-500">(occupied ÷ available × 100)</span>
        </div>
        <div class="flex flex-wrap items-center gap-3 rounded-xl bg-ksg-green px-4 py-3 text-white">
            <span class="text-sm text-white/80">Accommodation revenue</span>
            <span class="text-2xl font-bold tabular-nums">KES <output data-hostel-revenue>0.00</output></span>
            <span class="text-xs text-white/80">(all hostels, at the rates entered)</span>
        </div>
    </div>
</x-form-section>

<x-form-section title="Additional Information" letter="D" collapsible :open="filled($record->maintenance_issues) || filled($record->incidents) || filled($record->operational_notes) || filled($record->comments)">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-field type="textarea" name="maintenance_issues" label="Maintenance issues" :value="$record->maintenance_issues" />
        <x-field type="textarea" name="incidents" label="Room-related incidents" :value="$record->incidents" />
        <x-field type="textarea" name="operational_notes" label="Special operational notes" :value="$record->operational_notes" />
        <x-field type="textarea" name="comments" label="Additional comments" :value="$record->comments" />
    </div>
</x-form-section>
