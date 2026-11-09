{{-- Definition list of label => value pairs. --}}
@props(['items', 'cols' => 'sm:grid-cols-2 lg:grid-cols-3'])
<dl {{ $attributes->class("grid gap-x-6 gap-y-4 text-sm {$cols}") }}>
    @foreach ($items as $label => $value)
        <div class="min-w-0">
            <dt class="text-neutral-500">{{ $label }}</dt>
            <dd class="mt-0.5 break-words font-medium text-ksg-ink">{{ ($value === null || $value === '') ? '—' : $value }}</dd>
        </div>
    @endforeach
</dl>
