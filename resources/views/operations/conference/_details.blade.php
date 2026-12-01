<x-form-section title="Conference details">
    <dl class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        @foreach (['KSG participants' => $record->ksg_participants, 'External participants' => $record->external_participants, 'Number of days' => $record->number_of_days, 'Total participants' => $record->total_participants] as $label => $value)
            <div @class(['rounded-xl px-4 py-3', 'bg-ksg-green text-white' => $loop->last, 'bg-ksg-cream' => ! $loop->last])>
                <dt @class(['text-xs', 'text-white/80' => $loop->last, 'text-neutral-500' => ! $loop->last])>{{ $label }}</dt>
                <dd class="mt-1 text-xl font-bold tabular-nums">{{ number_format($value) }}</dd>
            </div>
        @endforeach
    </dl>
    <x-dl class="mt-6" :items="[
        'Organiser' => $record->organiser, 'Organising department' => $record->organising_department, 'Category' => $record->category?->name,
        'Charge basis' => $record->conference_package?->label(),
        'Dates' => ($record->start_date?->format('j M Y') ?? '—').' – '.($record->end_date?->format('j M Y') ?? '—'),
        'Times' => $record->start_time ? substr($record->start_time, 0, 5).' – '.substr((string) $record->end_time, 0, 5) : null,
        'Venue / room' => trim($record->venue.' '.($record->room ? '· '.$record->room : '')),
        'Conference status' => $record->conference_status->label().' (currently '.$record->timeline().')',
        'Description' => $record->description,
    ]" />
    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <div class="rounded-xl border border-neutral-200 p-4">
            <h3 class="text-sm font-semibold">Accommodation and facilities</h3>
            <x-dl class="mt-3" cols="grid-cols-2" :items="[
                'Accommodation required' => $record->accommodation_required ? 'Yes' : 'No',
                'Rooms required / allocated' => $record->accommodation_required ? $record->rooms_required.' / '.$record->rooms_allocated : null,
                'Facilities required' => $record->facilities_required, 'Additional requirements' => $record->additional_requirements,
            ]" />
        </div>
        <div class="rounded-xl border border-neutral-200 p-4">
            <h3 class="text-sm font-semibold">Catering requirements</h3>
            <x-dl class="mt-3" cols="grid-cols-2" :items="[
                'Catering required' => $record->catering_required ? 'Yes' : 'No',
                'Breakfast / lunch / dinner' => $record->catering_required ? $record->breakfast_count.' / '.$record->lunch_count.' / '.$record->dinner_count : null,
                'Refreshments' => $record->catering_required ? $record->refreshments_count : null, 'Special requirements' => $record->special_catering,
            ]" />
        </div>
    </div>
    <x-dl class="mt-6" cols="sm:grid-cols-1" :items="['Additional comments' => $record->comments]" />
    @if ($record->attachments->isNotEmpty())
        <h3 class="mt-6 text-sm font-semibold">Supporting documents</h3>
        <ul class="mt-2 divide-y divide-neutral-100 text-sm">
            @foreach ($record->attachments as $file)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <a class="ksg-link" href="{{ route('conferences.attachment', [$record, $file]) }}">{{ $file->original_name }}</a>
                    <span class="text-xs text-neutral-500">{{ number_format($file->size / 1024) }} KB · {{ $file->uploader->name }} · {{ $file->created_at->format('j M Y H:i') }}</span>
                </li>
            @endforeach
        </ul>
    @endif
    @can('updateConferenceStatus', $record)
        <form method="POST" action="{{ route('conferences.status', $record) }}" class="mt-6 flex flex-wrap items-end gap-3 rounded-xl bg-ksg-cream p-4">
            @csrf @method('PATCH')
            <div>
                <label for="cs" class="ksg-label text-xs">Update conference status</label>
                <select id="cs" name="conference_status" class="ksg-input mt-1 py-2">
                    @foreach (\App\Enums\ConferenceStatus::options() as $v => $l)<option value="{{ $v }}" @selected($record->conference_status->value === $v)>{{ $l }}</option>@endforeach
                </select>
            </div>
            <button class="ksg-btn-secondary">Update status</button>
        </form>
    @endcan
</x-form-section>
