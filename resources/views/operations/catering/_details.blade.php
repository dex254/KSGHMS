<x-form-section title="Catering figures">
    <dl class="grid grid-cols-2 gap-4 lg:grid-cols-5">
        @foreach (['Paid KSG staff fed' => $record->paid_staff, 'Unpaid KSG staff fed' => $record->unpaid_staff, 'Total KSG staff fed' => $record->total_staff,
                   'Other participants fed' => $record->other_participants, 'Total participants fed' => $record->total_participants] as $label => $value)
            <div @class(['rounded-xl px-4 py-3', 'bg-ksg-green text-white' => $loop->last, 'bg-ksg-cream' => ! $loop->last])>
                <dt @class(['text-xs', 'text-white/80' => $loop->last, 'text-neutral-500' => ! $loop->last])>{{ $label }}</dt>
                <dd class="mt-1 text-xl font-bold tabular-nums">{{ number_format($value) }}</dd>
            </div>
        @endforeach
    </dl>
    @if ($record->participantCounts->isNotEmpty())
        <h3 class="mt-6 text-sm font-semibold">Other participants by category</h3>
        <ul class="mt-2 divide-y divide-neutral-100 text-sm">
            @foreach ($record->participantCounts as $count)
                <li class="flex justify-between py-2"><span>{{ $count->category->name }}</span><span class="font-medium tabular-nums">{{ number_format($count->participants) }}</span></li>
            @endforeach
        </ul>
    @endif
    @if ($record->mealCounts->isNotEmpty())
        @php $mealCounts = $record->mealCounts->keyBy('meal'); @endphp
        <h3 class="mt-6 text-sm font-semibold">Meals served</h3>
        <div class="ksg-table-wrap mt-2">
            <table class="ksg-table">
                <thead><tr><th>Meal</th><th class="text-right">Paid KSG staff</th><th class="text-right">Unpaid KSG staff</th><th class="text-right">Other participants</th></tr></thead>
                <tbody>
                @foreach (\App\Services\Pricing\PriceCatalogue::MEALS as $meal => $mealLabel)
                    @continue(! $mealCounts->has($meal))
                    <tr>
                        <td>{{ $mealLabel }}</td>
                        @foreach (['paid_staff', 'unpaid_staff', 'other_participants'] as $group)
                            <td class="text-right tabular-nums">{{ number_format($mealCounts[$meal]->{$group}) }}</td>
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    <x-dl class="mt-6" :items="['Department / unit' => $record->department, 'Notes' => $record->notes]" cols="sm:grid-cols-2" />
</x-form-section>
