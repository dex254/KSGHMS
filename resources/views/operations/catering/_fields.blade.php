<x-form-section title="KSG Staff Fed" letter="B" description="Staff whose meals are paid for and staff fed without charge.">
    <div class="grid gap-5 sm:grid-cols-3">
        <x-field type="number" name="paid_staff" label="Paid KSG staff fed" required :value="$record->paid_staff" />
        <x-field type="number" name="unpaid_staff" label="Unpaid KSG staff fed" required :value="$record->unpaid_staff" />
        <div>
            <span class="ksg-label">Total KSG staff fed</span>
            <output name="calc_total_staff" data-calc="sum" data-fields="paid_staff,unpaid_staff" class="mt-1.5 block rounded-lg border border-ksg-green/20 bg-ksg-green-50 px-3.5 py-2.5 text-[15px] font-semibold tabular-nums text-ksg-green">0</output>
            <p class="mt-1 text-xs text-neutral-500">Calculated: paid + unpaid.</p>
        </div>
    </div>
</x-form-section>

<x-form-section title="Other Participants" letter="C" description="Programme participants, guests and others fed.">
    @if ($categories->isNotEmpty())
        <p class="mb-3 text-sm text-neutral-600">Enter figures by category, or leave the categories blank and enter one overall figure.</p>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($categories as $category)
                <x-field type="number" :name="'participants['.$category->id.']'" :label="$category->name" :value="$breakdown[$category->id] ?? null" data-sum-into="other_participants" :help="$category->description" />
            @endforeach
        </div>
    @endif
    <div class="mt-5 grid gap-5 sm:grid-cols-2">
        <x-field type="number" name="other_participants" label="Number of other participants fed" required :value="$record->other_participants">
            <p class="mt-1 hidden text-xs text-ksg-green" data-sum-note>Calculated from the categories above.</p>
        </x-field>
        <x-field type="textarea" name="notes" label="Additional notes" :value="$record->notes" rows="2" />
    </div>
</x-form-section>

@php
    // Meal charges of the campus price list (or the prices fixed at submission), by meal.
    $mealRates = collect($pricingSheet['terms'] ?? [])->keyBy('key');
    $groups = \App\Http\Requests\Records\CateringRecordRequest::MEAL_GROUPS;
@endphp
<x-form-section title="Meals Served" letter="D" description="Servings of each meal by group. Paid KSG staff and other participants are charged per serving at the campus meal charges; unpaid staff eat free.">
    <div class="ksg-table-wrap rounded-xl border border-neutral-200">
        <table class="ksg-table min-w-[40rem]">
            <thead><tr>
                <th>Meal</th><th>Paid KSG staff</th><th>Unpaid KSG staff</th><th>Other participants</th><th class="text-right">Charge per serving (KES)</th>
            </tr></thead>
            <tbody>
            @foreach (\App\Services\Pricing\PriceCatalogue::MEALS as $meal => $mealLabel)
                <tr>
                    <td class="font-medium">{{ $mealLabel }}</td>
                    @foreach ($groups as $group => $groupLabel)
                        @php
                            $id = "m_{$meal}_{$group}";
                            $err = $errors->first("meals.{$meal}.{$group}");
                        @endphp
                        <td>
                            <label class="sr-only" for="{{ $id }}">{{ $mealLabel }} servings, {{ $groupLabel }}</label>
                            <input id="{{ $id }}" type="number" min="0" step="1" inputmode="numeric" name="meals[{{ $meal }}][{{ $group }}]"
                                   value="{{ old("meals.{$meal}.{$group}", $meals->get($meal)?->{$group}) }}" class="ksg-input w-28 py-2"
                                   @if ($err) aria-invalid="true" title="{{ $err }}" @endif>
                            @if ($err)<p class="mt-1 max-w-[12rem] text-xs text-red-700">{{ $err }}</p>@endif
                        </td>
                    @endforeach
                    <td class="text-right tabular-nums">{{ $mealRates->has($meal) ? number_format($mealRates[$meal]['rate'], 2) : 'Not charged' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <p class="mt-2 text-xs text-neutral-500">Breakfast, lunch and dinner servings cannot exceed the people fed in each group. Tea may be served more than once a day.</p>
</x-form-section>

<x-form-section title="Summary" letter="E" description="Calculated automatically as you type.">
    <dl class="grid grid-cols-2 gap-4 lg:grid-cols-5">
        @foreach ([
            ['Paid KSG staff', 'sum', 'paid_staff'],
            ['Unpaid KSG staff', 'sum', 'unpaid_staff'],
            ['Total KSG staff', 'sum', 'paid_staff,unpaid_staff'],
            ['Other participants', 'sum', 'other_participants'],
            ['Grand total fed', 'sum', 'paid_staff,unpaid_staff,other_participants'],
        ] as [$label, $calc, $fields])
            <div @class(['rounded-xl px-4 py-3', 'bg-ksg-green text-white' => $loop->last, 'bg-ksg-cream' => ! $loop->last])>
                <dt @class(['text-xs', 'text-white/80' => $loop->last, 'text-neutral-500' => ! $loop->last])>{{ $label }}</dt>
                <dd class="mt-1 text-xl font-bold tabular-nums"><output data-calc="{{ $calc }}" data-fields="{{ $fields }}">0</output></dd>
            </div>
        @endforeach
    </dl>
</x-form-section>
