<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset(config('ksg.logo')) }}">
    <title>@yield('title', 'Sign in') · {{ config('ksg.institution') }}</title>

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-white font-sans">
<div class="flex min-h-screen flex-col">

    {{-- Thin brand rule --}}
    <div class="flex h-1 w-full" aria-hidden="true">
        <span class="flex-[6] bg-ksg-brown"></span>
        <span class="flex-[3] bg-ksg-lime"></span>
        <span class="flex-1 bg-ksg-green"></span>
    </div>

    <main class="flex flex-1 items-center">
        <div class="mx-auto grid w-full max-w-6xl gap-12 px-5 py-10 sm:px-8 sm:py-14 lg:grid-cols-[1.1fr_1fr] lg:gap-20 lg:py-20">

            {{-- Institutional identification --}}
            <section class="flex flex-col justify-center" aria-labelledby="institution-name">
                <x-ksg-logo size="lg" />

                <p class="mt-8 text-xs font-semibold uppercase tracking-[0.18em] text-ksg-green">
                    {{ config('ksg.system_short_name') }}
                </p>
                <h1 id="institution-name" class="mt-3 text-3xl font-bold tracking-tight text-ksg-brown sm:text-4xl">
                    {{ config('ksg.institution') }}
                </h1>
                <p class="mt-4 max-w-md text-base leading-relaxed text-neutral-700 sm:text-lg">
                    {{ config('ksg.system_name') }}.
                </p>

                <ul class="mt-8 hidden flex-wrap gap-2 sm:flex" aria-label="System services">
                    @foreach (['Hospitality', 'Housekeeping', 'Catering', 'Conference'] as $service)
                        <li class="inline-flex items-center gap-2 rounded-full border border-neutral-200 px-3.5 py-1.5 text-sm text-neutral-700">
                            <span class="h-1.5 w-1.5 rounded-full bg-ksg-green" aria-hidden="true"></span>
                            {{ $service }}
                        </li>
                    @endforeach
                </ul>
            </section>

            {{-- Authentication panel --}}
            <section class="flex items-center">
                <div class="w-full rounded-2xl border border-neutral-200 bg-white p-6 shadow-[0_1px_2px_rgba(0,0,0,0.04),0_12px_32px_-12px_rgba(127,98,44,0.18)] sm:p-10">
                    @yield('content')
                </div>
            </section>
        </div>
    </main>

    <footer class="border-t border-neutral-100">
        <div class="mx-auto flex max-w-6xl flex-col gap-2 px-5 py-6 text-xs text-neutral-500 sm:flex-row sm:items-center sm:justify-between sm:px-8">
            <p>&copy; {{ now()->year }} {{ config('ksg.institution') }}. All rights reserved.</p>
            <p>Authorised use only &middot; Activity is monitored and logged.Powered By Denis </p>
        </div>
    </footer>
</div>
@stack('scripts')
</body>
</html>
