@props(['indicator', 'label' => null])
<span class="inline-flex items-center gap-1.5">
    <span class="h-2.5 w-2.5 rounded-full ksg-dot-{{ $indicator }}" aria-hidden="true"></span>
    @if ($label !== null)<span>{{ $label }}</span>@endif
</span>
