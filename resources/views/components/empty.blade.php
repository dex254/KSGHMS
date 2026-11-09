@props(['title' => 'Nothing here yet', 'message' => null])
<div {{ $attributes->class('px-6 py-12 text-center') }}>
    <p class="font-medium text-ksg-ink">{{ $title }}</p>
    @if ($message)<p class="mt-1 text-sm text-neutral-500">{{ $message }}</p>@endif
    {{ $slot }}
</div>
