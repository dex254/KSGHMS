<x-form-section title="Service and beneficiaries">
    <dl class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        @foreach (['Guests served' => $record->guests_served, 'KSG staff served' => $record->ksg_staff_served, 'External guests served' => $record->external_guests_served, 'Total beneficiaries' => $record->total_beneficiaries] as $label => $value)
            <div @class(['rounded-xl px-4 py-3', 'bg-ksg-green text-white' => $loop->last, 'bg-ksg-cream' => ! $loop->last])>
                <dt @class(['text-xs', 'text-white/80' => $loop->last, 'text-neutral-500' => ! $loop->last])>{{ $label }}</dt>
                <dd class="mt-1 text-xl font-bold tabular-nums">{{ number_format($value) }}</dd>
            </div>
        @endforeach
    </dl>
    <x-dl class="mt-6" :items="[
        'Service category' => $record->category?->name, 'Type of service provided' => $record->service_type, 'Nature of event or activity' => $record->event_nature,
        'Service description' => $record->service_description, 'Resources required' => $record->resources_required, 'Resources utilised' => $record->resources_utilised,
        'Additional operational costs' => $record->additional_costs !== null ? 'KES '.number_format((float) $record->additional_costs, 2) : null,
        'Service duration' => $record->duration_hours !== null ? $record->duration_hours.' hours' : null, 'Additional notes' => $record->notes,
    ]" />
</x-form-section>
