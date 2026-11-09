@props(['size' => 'md'])

@php
    $logo = config('ksg.logo');
    $hasLogo = $logo && file_exists(public_path($logo));
    $dimensions = match ($size) {
        'sm' => 'h-9',
        'lg' => 'h-16 sm:h-20',
        default => 'h-12',
    };
    $monogram = match ($size) {
        'sm' => 'h-9 w-9 text-xs',
        'lg' => 'h-16 w-16 sm:h-20 sm:w-20 text-lg sm:text-xl',
        default => 'h-12 w-12 text-sm',
    };
@endphp

@if ($hasLogo)
    <img src="{{ asset($logo) }}" alt="{{ config('ksg.institution') }} logo" {{ $attributes->class([$dimensions, 'w-auto']) }}>
@else
    {{-- Placeholder until the official logo is placed at public/{{ $logo }} --}}
    <span {{ $attributes->class([$monogram, 'inline-flex shrink-0 items-center justify-center rounded-full border-2 border-ksg-brown bg-white font-bold tracking-wider text-ksg-brown ring-4 ring-ksg-lime/30']) }}
          role="img" aria-label="{{ config('ksg.institution') }} logo">KSG</span>
@endif
