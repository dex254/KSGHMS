@extends('layouts.app')

@section('title', 'Profile')

@section('content')
    <div class="mx-auto max-w-3xl">
        <section class="ksg-card p-6 sm:p-8">
            <div class="flex items-center gap-4">
                <span class="inline-flex h-14 w-14 items-center justify-center rounded-full bg-ksg-brown text-lg font-semibold text-white ring-4 ring-ksg-lime/30" aria-hidden="true">
                    {{ $user->initials() }}
                </span>
                <div>
                    <h1 class="text-xl font-bold tracking-tight text-ksg-ink">{{ $user->name }}</h1>
                    <p class="text-sm text-neutral-600">{{ $user->job_title ?? 'Staff member' }}{{ $user->department ? ' · '.$user->department : '' }}</p>
                </div>
            </div>

            <dl class="mt-8 grid gap-x-8 gap-y-5 border-t border-neutral-100 pt-6 text-sm sm:grid-cols-2">
                @foreach ([
                    'Institutional email' => $user->email,
                    'Staff number' => $user->staff_number ?? '—',
                    'Phone' => $user->phone ?? '—',
                    'Role Centre' => $resolved->roleCentre->name,
                    'Roles' => $resolved->roles->pluck('name')->join(', '),
                    'Campus' => $resolved->campuses->isEmpty() ? 'All campuses' : $resolved->campuses->pluck('name')->join(', '),
                    'Last sign-in' => $user->last_login_at?->timezone(config('app.timezone'))->format('j M Y, H:i') ?? '—',
                ] as $label => $value)
                    <div>
                        <dt class="text-neutral-500">{{ $label }}</dt>
                        <dd class="mt-1 font-medium text-ksg-ink break-words">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <x-security-notice class="mt-6">
            Your profile details are managed through the Staff Database. Contact ICT support at {{ config('ksg.support_email') }} to request a change.
        </x-security-notice>
    </div>
@endsection
