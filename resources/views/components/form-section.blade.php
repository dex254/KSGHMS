@props(['title', 'letter' => null, 'description' => null, 'collapsible' => false, 'open' => true])
@if ($collapsible)
    <details {{ $attributes->class('ksg-card group') }} @if ($open) open @endif>
        <summary class="flex cursor-pointer list-none items-start justify-between gap-4 px-5 py-4 sm:px-6 [&::-webkit-details-marker]:hidden">
            <div>
                <h2 class="font-semibold text-ksg-ink">@if ($letter)<span class="mr-2 text-ksg-brown">Section {{ $letter }}</span>@endif{{ $title }}</h2>
                @if ($description)<p class="mt-0.5 text-sm text-neutral-500">{{ $description }}</p>@endif
            </div>
            <svg class="mt-1 h-5 w-5 shrink-0 text-neutral-400 transition group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
        </summary>
        <div class="border-t border-neutral-100 px-5 py-5 sm:px-6">{{ $slot }}</div>
    </details>
@else
    <section {{ $attributes->class('ksg-card') }}>
        <div class="px-5 pt-5 sm:px-6">
            <h2 class="font-semibold text-ksg-ink">@if ($letter)<span class="mr-2 text-ksg-brown">Section {{ $letter }}</span>@endif{{ $title }}</h2>
            @if ($description)<p class="mt-0.5 text-sm text-neutral-500">{{ $description }}</p>@endif
        </div>
        <div class="px-5 py-5 sm:px-6">{{ $slot }}</div>
    </section>
@endif
