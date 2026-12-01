{{-- One package line of a hostel: room type and board basis, participant and staff rooms. Rates come from the campus price list. --}}
@php
    $at = "hostels.{$key}.lines.{$index}";
    $id = 'h_'.$key.'_'.$index;
    $selected = (string) ($line['package'] ?? '');
@endphp
<tr data-hostel-line>
    <td>
        <label class="sr-only" for="{{ $id }}_package">{{ $hostelName }} room type and board basis</label>
        <select id="{{ $id }}_package" name="hostels[{{ $key }}][lines][{{ $index }}][package]" data-line-field="package" class="ksg-input w-72 py-2"
                @if ($errors->has("{$at}.package")) aria-invalid="true" @endif>
            <option value="">Choose room type and board…</option>
            @foreach ($packages as $package)
                <option value="{{ $package['value'] }}" data-rate="{{ $package['rate'] }}" data-staff-rate="{{ $package['staff_rate'] }}" @selected($selected === $package['value'])>{{ $package['label'] }}</option>
            @endforeach
        </select>
        @error("{$at}.package")<p class="mt-1 max-w-[18rem] text-xs text-red-700">{{ $message }}</p>@enderror
    </td>
    @foreach (['participant_rooms' => ['Participant rooms', 'data-line-rate'], 'staff_rooms' => ['Staff rooms', 'data-line-staff-rate']] as $field => [$label, $rateAttribute])
        <td>
            <label class="sr-only" for="{{ $id }}_{{ $field }}">{{ $hostelName }} {{ $label }}</label>
            <input id="{{ $id }}_{{ $field }}" type="number" min="0" step="1" inputmode="numeric" name="hostels[{{ $key }}][lines][{{ $index }}][{{ $field }}]"
                   value="{{ $line[$field] ?? '' }}" data-line-field="{{ $field }}" class="ksg-input w-24 py-2" @if ($errors->has("{$at}.{$field}")) aria-invalid="true" @endif>
            <p class="mt-1 text-xs text-neutral-500">at KES <output {{ $rateAttribute }}>—</output></p>
            @error("{$at}.{$field}")<p class="mt-1 max-w-[12rem] text-xs text-red-700">{{ $message }}</p>@enderror
        </td>
    @endforeach
    <td class="text-right font-medium tabular-nums"><output data-line-amount>0.00</output></td>
    <td class="text-right"><button type="button" class="ksg-link text-xs !text-red-700" data-remove-line>Remove</button></td>
</tr>
