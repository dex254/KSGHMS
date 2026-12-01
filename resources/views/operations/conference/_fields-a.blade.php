<div class="mt-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
    <x-field name="name" label="Conference name" required :value="$record->name" span="sm:col-span-2" />
    <div>
        <span class="ksg-label">Conference reference number</span>
        <p class="mt-1.5 rounded-lg border {{ $record->exists ? 'border-neutral-200 bg-neutral-50 font-mono' : 'border-dashed border-neutral-300 text-neutral-500' }} px-3.5 py-2.5 text-sm">{{ $record->exists ? $record->reference : 'Generated when saved' }}</p>
    </div>
    <x-field name="organiser" label="Conference organiser" required :value="$record->organiser" />
    <x-field name="organising_department" label="Organising department" :value="$record->organising_department" />
    <x-field type="select" name="category_id" label="Conference category" :value="$record->category_id" :options="$categories->pluck('name', 'id')" />
    <x-field type="select" name="conference_package" label="Charge basis" required :value="$record->conference_package?->value ?? \App\Enums\ConferencePackage::FullDay->value"
             :options="\App\Enums\ConferencePackage::options()" :placeholder="false"
             help="Packages include the conference room, equipment, tea breaks and lunch. Venue hire is charged by group size, with meals per serving." />
    <x-field type="textarea" name="description" label="Conference description" :value="$record->description" rows="2" span="sm:col-span-2 lg:col-span-3" />
</div>
