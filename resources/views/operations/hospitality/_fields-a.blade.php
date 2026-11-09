<div class="mt-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
    <x-field type="select" name="category_id" label="Type of hospitality service" required :value="$record->category_id" :options="$categories->pluck('name', 'id')" />
    <div class="sm:col-span-1 lg:col-span-2">
        <x-field type="textarea" name="service_description" label="Service description" required :value="$record->service_description" rows="2" />
    </div>
    @if ($record->exists)
        <div><span class="ksg-label">Service reference number</span><p class="mt-1.5 rounded-lg border border-neutral-200 bg-neutral-50 px-3.5 py-2.5 font-mono text-sm">{{ $record->reference }}</p></div>
    @else
        <div><span class="ksg-label">Service reference number</span><p class="mt-1.5 rounded-lg border border-dashed border-neutral-300 px-3.5 py-2.5 text-sm text-neutral-500">Generated when saved</p></div>
    @endif
</div>
