@props(['href' => null])
<li class="flex items-center gap-1.5">
    <svg class="h-3.5 w-3.5 text-neutral-300" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 01.02-1.06L11.168 10 7.23 6.29a.75.75 0 111.04-1.08l4.5 4.25a.75.75 0 010 1.08l-4.5 4.25a.75.75 0 01-1.06-.02z" clip-rule="evenodd"/></svg>
    @if ($href)
        <a href="{{ $href }}" class="hover:text-ksg-green">{{ $slot }}</a>
    @else
        <span class="text-neutral-700" aria-current="page">{{ $slot }}</span>
    @endif
</li>
