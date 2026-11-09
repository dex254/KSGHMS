<x-form-section title="Beneficiaries" letter="B">
    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
        <x-field type="number" name="guests_served" label="Number of guests served" required :value="$record->guests_served" help="Invited and programme guests." />
        <x-field type="number" name="ksg_staff_served" label="Number of KSG staff served" required :value="$record->ksg_staff_served" />
        <x-field type="number" name="external_guests_served" label="Number of external guests served" required :value="$record->external_guests_served" />
        <div>
            <span class="ksg-label">Total beneficiaries served</span>
            <output data-calc="sum" data-fields="guests_served,ksg_staff_served,external_guests_served" class="mt-1.5 block rounded-lg border border-ksg-green/20 bg-ksg-green-50 px-3.5 py-2.5 text-[15px] font-semibold tabular-nums text-ksg-green">0</output>
        </div>
    </div>
</x-form-section>

<x-form-section title="Service Details" letter="C">
    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
        <x-field name="service_type" label="Type of service provided" :value="$record->service_type" placeholder="e.g. Tea service, Guest reception" />
        <x-field name="event_nature" label="Nature of the event or activity" :value="$record->event_nature" />
        <x-field type="number" name="duration_hours" label="Service duration (hours)" :value="$record->duration_hours" step="0.25" />
        <x-field type="textarea" name="resources_required" label="Resources required" :value="$record->resources_required" />
        <x-field type="textarea" name="resources_utilised" label="Resources utilised" :value="$record->resources_utilised" />
        @if ($canRecordCosts)
            <x-field type="number" name="additional_costs" label="Additional operational costs (KES)" :value="$record->additional_costs" step="0.01" help="Only authorised officers can record costs." />
        @endif
        <x-field type="textarea" name="notes" label="Additional notes" :value="$record->notes" span="sm:col-span-2 lg:col-span-3" />
    </div>
</x-form-section>
