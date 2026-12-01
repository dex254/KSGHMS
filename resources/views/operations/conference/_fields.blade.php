<x-form-section title="Conference Schedule" letter="B" description="Several conferences can be registered for the same campus and date.">
    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
        <x-field type="date" name="start_date" label="Start date" required :value="$record->start_date" />
        <x-field type="date" name="end_date" label="End date" required :value="$record->end_date" />
        <x-field type="time" name="start_time" label="Start time" :value="$record->start_time ? substr($record->start_time, 0, 5) : null" />
        <x-field type="time" name="end_time" label="End time" :value="$record->end_time ? substr($record->end_time, 0, 5) : null" />
        <x-field name="venue" label="Conference venue" required :value="$record->venue" />
        <x-field name="room" label="Conference room" :value="$record->room" />
        <div>
            <span class="ksg-label">Number of days</span>
            <output name="calc_days" data-calc="days" data-fields="start_date,end_date" class="mt-1.5 block rounded-lg border border-ksg-green/20 bg-ksg-green-50 px-3.5 py-2.5 text-[15px] font-semibold tabular-nums text-ksg-green">0</output>
        </div>
        <x-field type="select" name="conference_status" label="Conference status" required :value="$record->conference_status" :options="\App\Enums\ConferenceStatus::options()" :placeholder="false" />
    </div>
</x-form-section>

<x-form-section title="Participant Information" letter="C">
    <div class="grid gap-5 sm:grid-cols-3">
        <x-field type="number" name="ksg_participants" label="Number of KSG participants" required :value="$record->ksg_participants" />
        <x-field type="number" name="external_participants" label="Number of external participants" required :value="$record->external_participants" />
        <div>
            <span class="ksg-label">Total participants</span>
            <output name="calc_participants" data-calc="sum" data-fields="ksg_participants,external_participants" class="mt-1.5 block rounded-lg border border-ksg-green/20 bg-ksg-green-50 px-3.5 py-2.5 text-[15px] font-semibold tabular-nums text-ksg-green">0</output>
        </div>
    </div>
</x-form-section>

<x-form-section title="Accommodation and Facilities" letter="D">
    <label class="flex items-center gap-3 text-sm font-medium">
        <input type="hidden" name="accommodation_required" value="0">
        <input type="checkbox" name="accommodation_required" value="1" @checked(old('accommodation_required', $record->accommodation_required)) class="h-5 w-5 rounded border-neutral-300 text-ksg-green focus:ring-ksg-lime">
        Accommodation required
    </label>
    <div class="mt-4 grid gap-5 sm:grid-cols-2" data-show-when="accommodation_required">
        <x-field type="number" name="rooms_required" label="Number of rooms required" :value="$record->rooms_required" />
        <x-field type="number" name="rooms_allocated" label="Rooms allocated" :value="$record->rooms_allocated" />
    </div>
    <div class="mt-5 grid gap-5 sm:grid-cols-2">
        <x-field type="textarea" name="facilities_required" label="Conference facilities required" :value="$record->facilities_required" placeholder="e.g. Projector, PA system, breakout rooms" />
        <x-field type="textarea" name="additional_requirements" label="Additional requirements" :value="$record->additional_requirements" />
    </div>
</x-form-section>

<x-form-section title="Catering Requirements" letter="E">
    <label class="flex items-center gap-3 text-sm font-medium">
        <input type="hidden" name="catering_required" value="0">
        <input type="checkbox" name="catering_required" value="1" @checked(old('catering_required', $record->catering_required)) class="h-5 w-5 rounded border-neutral-300 text-ksg-green focus:ring-ksg-lime">
        Catering required
    </label>
    <div class="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-4" data-show-when="catering_required">
        <x-field type="number" name="breakfast_count" label="Breakfast" :value="$record->breakfast_count" help="Number of servings" />
        <x-field type="number" name="lunch_count" label="Lunch" :value="$record->lunch_count" help="Number of servings" />
        <x-field type="number" name="dinner_count" label="Dinner" :value="$record->dinner_count" help="Number of servings" />
        <x-field type="number" name="refreshments_count" label="Refreshments" :value="$record->refreshments_count" help="Number of servings" />
        <x-field type="textarea" name="special_catering" label="Special catering requirements" :value="$record->special_catering" span="sm:col-span-2 lg:col-span-4" />
    </div>
</x-form-section>

<x-form-section title="Additional Information" letter="F" collapsible :open="filled($record->comments) || $errors->has('documents.*')">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-field type="textarea" name="comments" label="Additional comments" :value="$record->comments" />
        <div>
            <label for="documents" class="ksg-label">Supporting documents</label>
            <input id="documents" type="file" name="documents[]" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png" class="mt-1.5 block w-full text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-ksg-green-50 file:px-4 file:py-2 file:font-medium file:text-ksg-green">
            <p class="mt-1 text-xs text-neutral-500">Up to 5 files, 10 MB each (PDF, Office documents, images).</p>
            @foreach ($errors->get('documents.*') as $messages)<p class="mt-1 text-xs text-red-700">{{ $messages[0] }}</p>@endforeach
            @if ($record->exists && $record->attachments()->exists())
                <ul class="mt-2 text-sm">
                    @foreach ($record->attachments as $file)<li>· {{ $file->original_name }}</li>@endforeach
                </ul>
            @endif
        </div>
    </div>
</x-form-section>
