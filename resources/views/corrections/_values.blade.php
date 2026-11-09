{{-- Original vs proposed values table with inputs. --}}
<div class="ksg-table-wrap">
    <table class="ksg-table">
        <thead><tr><th>Field</th><th>Original value</th><th>{{ $inputLabel }}</th></tr></thead>
        <tbody>
        @foreach ($fields as $field => $label)
            @php
                $original = $originals[$field] ?? null;
                $proposed = old("proposed.{$field}", $defaults[$field] ?? null);
                $isText = ! in_array($field, $numeric, true) && ! in_array($field, ['start_date', 'end_date'], true);
                $err = $errors->first("proposed.{$field}");
            @endphp
            <tr>
                <td class="font-medium">{{ $label }}</td>
                <td class="text-neutral-600">{{ $original === null || $original === '' ? '—' : \Illuminate\Support\Str::limit((string) $original, 80) }}</td>
                <td class="min-w-56">
                    <label class="sr-only" for="p_{{ $field }}">{{ $label }}</label>
                    @if (in_array($field, ['start_date', 'end_date'], true))
                        <input id="p_{{ $field }}" type="date" name="proposed[{{ $field }}]" value="{{ $proposed }}" class="ksg-input py-2" @if ($err) aria-invalid="true" @endif>
                    @elseif ($isText)
                        <textarea id="p_{{ $field }}" name="proposed[{{ $field }}]" rows="1" class="ksg-input py-2" @if ($err) aria-invalid="true" @endif placeholder="Leave blank if unchanged">{{ $proposed }}</textarea>
                    @else
                        <input id="p_{{ $field }}" type="number" min="0" step="{{ in_array($field, ['additional_costs', 'duration_hours'], true) ? '0.01' : '1' }}" name="proposed[{{ $field }}]" value="{{ $proposed }}" class="ksg-input py-2" @if ($err) aria-invalid="true" @endif placeholder="Unchanged">
                    @endif
                    @if ($err)<p class="mt-1 text-xs text-red-700">{{ $err }}</p>@endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
