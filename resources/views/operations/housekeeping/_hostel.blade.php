{{-- A hostel and its package lines for the day. Existing hostel names and room categories are fixed; a new one carries its name and category until saved. --}}
@php $lines = $lines === [] ? [0 => []] : $lines; @endphp
<div class="overflow-hidden rounded-xl border border-neutral-200" data-hostel="{{ $key }}" data-next-index="{{ max(array_keys($lines)) + 1 }}">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-neutral-100 bg-ksg-cream px-4 py-3">
        <div>
            <h3 class="font-semibold text-ksg-ink">
                <span data-hostel-title>{{ $name }}</span>
                @if ($isNew)
                    <input type="hidden" name="hostels[{{ $key }}][name]" value="{{ $name }}" data-hostel-name>
                    <input type="hidden" name="hostels[{{ $key }}][category_id]" value="{{ $categoryId ?? '' }}" data-hostel-category>
                    <span class="ml-2 text-xs font-medium text-ksg-brown">New hostel</span>
                @endif
            </h3>
            <p class="text-xs text-neutral-500" data-hostel-categories>{{ $categoryNames }}</p>
        </div>
        <p class="text-sm text-neutral-600">
            <span data-hostel-rooms>0</span> rooms · KES <strong class="tabular-nums text-ksg-ink" data-hostel-amount>0.00</strong>
        </p>
    </div>
    @foreach (["hostels.{$key}.name", "hostels.{$key}.category_id", "hostels.{$key}"] as $field)
        @error($field)<p class="px-4 pt-2 text-xs font-medium text-red-700">{{ $message }}</p>@enderror
    @endforeach
    <div class="ksg-table-wrap">
        <table class="ksg-table min-w-[48rem]">
            <thead><tr>
                <th>Room type and board basis</th><th>Participant rooms</th><th>Staff rooms</th>
                <th class="text-right">Amount (KES)</th><th><span class="sr-only">Remove</span></th>
            </tr></thead>
            <tbody data-hostel-lines>
            @foreach ($lines as $index => $line)
                @include('operations.housekeeping._hostel-line', ['key' => $key, 'index' => $index, 'line' => $line, 'hostelName' => $name, 'packages' => $packages])
            @endforeach
            </tbody>
        </table>
    </div>
    <template data-line-template>
        @include('operations.housekeeping._hostel-line', ['key' => $key, 'index' => '__INDEX__', 'line' => [], 'hostelName' => $name, 'packages' => $packages])
    </template>
    <div class="px-4 py-3">
        <button type="button" class="ksg-btn-secondary text-sm" data-add-line>Add package</button>
        <span class="ml-2 text-xs text-neutral-500">Use another line for each room type or board basis.</span>
    </div>
</div>
