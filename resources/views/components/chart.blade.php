@props(['id', 'config', 'title' => null, 'height' => 'h-72', 'hint' => null])
<div {{ $attributes->class('ksg-card p-4 sm:p-5') }}>
    @if ($title)
        <div class="mb-3 flex items-baseline justify-between gap-2">
            <h3 class="text-sm font-semibold text-ksg-ink">{{ $title }}</h3>
            @if ($hint)<span class="text-xs text-neutral-500">{{ $hint }}</span>@endif
        </div>
    @endif
    <div class="relative {{ $height }}">
        <canvas data-chart="{{ $id }}" role="img" aria-label="{{ $title }}"></canvas>
    </div>
    <script type="application/json" id="{{ $id }}">@json($config)</script>
</div>
