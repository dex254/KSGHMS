<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset(config('ksg.logo')) }}">
    <title>@yield('title', 'Dashboard') · {{ config('ksg.system_short_name') }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-ksg-cream font-sans">
@php
    $user = auth()->user();
    $navUnread = $user->unreadNotifications()->count();
    $navigation = $roleCentre->navigation();
    // Active: the exact route, or a module's sub-pages (catering.show for catering.index)
    // when no other navigation item matches the current page exactly.
    $exactMatch = $navigation->flatMap(fn ($t) => $t['items'])->contains(fn ($i) => request()->routeIs($i['route']));
    $isActive = fn (array $item) => request()->routeIs($item['route'])
        || (! $exactMatch && str_ends_with($item['route'], '.index') && request()->routeIs(\Illuminate\Support\Str::beforeLast($item['route'], '.').'.*'));
@endphp
<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2">Skip to content</a>
<header class="sticky top-0 z-40 border-b border-neutral-200 bg-white/95 backdrop-blur">
    <div class="flex h-1 w-full" aria-hidden="true">
        <span class="flex-[6] bg-ksg-green"></span>
        <span class="flex-[3] bg-ksg-brown"></span>
        <span class="flex-1 bg-ksg-lime"></span>
    </div>
    <div class="mx-auto flex max-w-[90rem] items-center gap-3 px-4 py-2.5 sm:px-6">
        <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-3">
            <x-ksg-logo size="sm" />
            <span class="min-w-0 leading-tight">
                <span class="block truncate text-sm font-semibold text-ksg-green">{{ config('ksg.system_short_name') }}</span>
                <span class="block truncate text-xs text-neutral-500">{{ $roleCentre->roleCentre->name }}</span>
            </span>
        </a>

        {{-- Desktop navigation, generated from the user's Role Centre --}}
        <nav class="ml-4 hidden flex-1 items-center gap-0.5 lg:flex" aria-label="Main">
            @foreach ($navigation as $tab)
                @if ($tab['items']->count() === 1)
                    @php $item = $tab['items']->first(); $active = $isActive($item); @endphp
                    <a href="{{ route($item['route']) }}" @class([
                        'rounded-lg px-3 py-2 text-sm font-medium transition',
                        'bg-ksg-green-50 text-ksg-green' => $active,
                        'text-neutral-600 hover:bg-neutral-100 hover:text-ksg-ink' => ! $active,
                    ]) @if ($active) aria-current="page" @endif>{{ $tab['label'] === $item['label'] ? $item['label'] : $tab['label'] }}</a>
                @else
                    @php $groupActive = $tab['items']->contains(fn ($i) => $isActive($i)); @endphp
                    <details class="relative" data-dropdown>
                        <summary @class([
                            'flex cursor-pointer list-none items-center gap-1 rounded-lg px-3 py-2 text-sm font-medium transition [&::-webkit-details-marker]:hidden',
                            'bg-ksg-green-50 text-ksg-green' => $groupActive,
                            'text-neutral-600 hover:bg-neutral-100 hover:text-ksg-ink' => ! $groupActive,
                        ])>
                            {{ $tab['label'] }}
                            <svg class="h-4 w-4 opacity-60" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                        </summary>
                        <div class="absolute left-0 mt-1 w-60 rounded-xl border border-neutral-200 bg-white p-1.5 shadow-lg">
                            @foreach ($tab['items'] as $item)
                                <a href="{{ route($item['route']) }}" @class([
                                    'block rounded-lg px-3 py-2 text-sm transition',
                                    'bg-ksg-green-50 font-medium text-ksg-green' => $isActive($item),
                                    'text-neutral-700 hover:bg-neutral-100' => ! $isActive($item),
                                ])>{{ $item['label'] }}</a>
                            @endforeach
                        </div>
                    </details>
                @endif
            @endforeach
        </nav>

        <div class="ml-auto flex items-center gap-1">
            {{-- Notification bell --}}
            <a href="{{ route('notifications') }}" class="relative rounded-lg p-2 text-neutral-600 transition hover:bg-neutral-100 hover:text-ksg-ink" aria-label="Notifications, {{ $navUnread }} unread">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0"/></svg>
                @if ($navUnread > 0)
                    <span class="absolute -right-0.5 -top-0.5 inline-flex min-w-5 items-center justify-center rounded-full bg-ksg-lime px-1 text-[11px] font-bold text-ksg-ink ring-2 ring-white">{{ $navUnread > 99 ? '99+' : $navUnread }}</span>
                @endif
            </a>

            {{-- Profile menu --}}
            <details class="relative" data-dropdown>
                <summary class="flex cursor-pointer list-none items-center gap-2 rounded-lg p-1.5 transition hover:bg-neutral-100 [&::-webkit-details-marker]:hidden">
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-ksg-green text-xs font-semibold text-white ring-2 ring-ksg-lime/50" aria-hidden="true">{{ $user->initials() }}</span>
                    <span class="hidden max-w-36 truncate text-sm font-medium text-ksg-ink xl:block">{{ $user->name }}</span>
                    <span class="sr-only">Open profile menu</span>
                </summary>
                <div class="absolute right-0 mt-1 w-72 rounded-xl border border-neutral-200 bg-white p-1.5 shadow-lg">
                    <div class="border-b border-neutral-100 px-3 py-2.5">
                        <p class="truncate text-sm font-semibold text-ksg-ink">{{ $user->name }}</p>
                        <p class="truncate text-xs text-neutral-500">{{ $user->email }}</p>
                        <p class="mt-1 text-xs text-ksg-green">{{ $roleCentre->roles->pluck('name')->join(', ') }}</p>
                        <p class="text-xs text-neutral-500">{{ $roleCentre->hasAllCampusAccess() ? 'All campuses' : ($roleCentre->campuses->pluck('name')->join(', ') ?: 'No campus assigned') }}</p>
                    </div>
                    <a href="{{ route('profile') }}" class="mt-1 block rounded-lg px-3 py-2 text-sm text-neutral-700 hover:bg-neutral-100">My profile</a>
                    <a href="{{ route('notifications') }}" class="block rounded-lg px-3 py-2 text-sm text-neutral-700 hover:bg-neutral-100">Notification history</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="block w-full rounded-lg px-3 py-2 text-left text-sm font-medium text-red-700 hover:bg-red-50">Sign out</button>
                    </form>
                </div>
            </details>

            <button type="button" class="rounded-lg p-2 text-neutral-700 hover:bg-neutral-100 lg:hidden" data-nav-toggle aria-expanded="false" aria-controls="mobile-nav">
                <span class="sr-only">Menu</span>
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>
        </div>
    </div>

    {{-- Mobile / tablet navigation --}}
    <nav id="mobile-nav" class="hidden max-h-[75vh] overflow-y-auto border-t border-neutral-200 bg-white px-4 pb-4 lg:hidden" data-nav-panel aria-label="Main">
        @foreach ($navigation as $tab)
            @if ($tab['items']->count() > 1)
                <p class="mt-4 px-3 text-[11px] font-semibold uppercase tracking-wider text-neutral-400">{{ $tab['label'] }}</p>
            @endif
            @foreach ($tab['items'] as $item)
                <a href="{{ route($item['route']) }}" @class([
                    'mt-1 block rounded-lg px-3 py-2.5 text-[15px]',
                    'bg-ksg-green-50 font-medium text-ksg-green' => $isActive($item),
                    'text-neutral-700 hover:bg-neutral-100' => ! $isActive($item),
                ])>{{ $item['label'] }}</a>
            @endforeach
        @endforeach
    </nav>
</header>

<main id="main" class="mx-auto max-w-[90rem] px-4 py-6 sm:px-6 sm:py-8">
    @hasSection('breadcrumbs')
        <nav class="mb-4 text-sm text-neutral-500" aria-label="Breadcrumb">
            <ol class="flex flex-wrap items-center gap-1.5">
                <li><a href="{{ route('dashboard') }}" class="hover:text-ksg-green">Home</a></li>
                @yield('breadcrumbs')
            </ol>
        </nav>
    @endif

    @if (session('status'))
        <div class="mb-6 flex items-start gap-3 rounded-xl border border-ksg-green/20 bg-ksg-green-50 px-4 py-3 text-sm text-ksg-green" role="status">
            <svg class="mt-0.5 h-5 w-5 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd"/></svg>
            <span>{{ session('status') }}</span>
        </div>
    @endif
    @if ($errors->has('status') || $errors->has('record'))
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            {{ $errors->first('status') ?: $errors->first('record') }}
        </div>
    @endif

    @yield('content')
</main>

<footer class="mx-auto max-w-[90rem] px-4 pb-8 text-xs text-neutral-500 sm:px-6">
    &copy; {{ now()->year }} {{ config('ksg.institution') }} &middot; {{ config('ksg.system_name') }}
</footer>
@stack('scripts')
</body>
</html>
