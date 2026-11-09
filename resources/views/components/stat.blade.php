@props(['label', 'value', 'hint' => null, 'tone' => null, 'href' => null])
@php
    $toneClass = match ($tone) {
        'green' => 'border-l-emerald-500',
        'amber' => 'border-l-amber-400',
        'red' => 'border-l-red-500',
        'grey' => 'border-l-neutral-300',
        default => 'border-l-ksg-green/70',
    };
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->class(['ksg-card block border-l-4 px-4 py-4 transition', $toneClass, 'hover:shadow-md' => $href]) }}>
    <p class="text-xs font-medium uppercase tracking-wide text-neutral-500">{{ $label }}</p>
    <p class="mt-1.5 text-2xl font-bold tabular-nums tracking-tight text-ksg-ink">{{ is_numeric($value) ? number_format($value) : $value }}</p>
    @if ($hint)
        <p class="mt-0.5 text-xs text-neutral-500">{{ $hint }}</p>
    @endif
</{{ $tag }}>
