<div {{ $attributes->class('flex gap-3 rounded-xl bg-ksg-green-50 px-4 py-3.5 text-sm leading-relaxed text-neutral-700') }}>
    <svg class="mt-0.5 h-5 w-5 shrink-0 text-ksg-green" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3l7.5 3v5.25c0 4.5-3.1 8.4-7.5 9.75-4.4-1.35-7.5-5.25-7.5-9.75V6L12 3z"/>
        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4"/>
    </svg>
    <p>{{ $slot }}</p>
</div>
