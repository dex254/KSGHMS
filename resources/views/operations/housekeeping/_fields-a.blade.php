<div class="mt-5 grid gap-5 sm:grid-cols-2">
    <x-field type="select" name="housekeeper_id" label="Responsible housekeeper" :value="$record->housekeeper_id"
             :options="$housekeepers->pluck('name', 'id')" placeholder="Select housekeeper" />
</div>
