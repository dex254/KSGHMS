@extends('layouts.guest')

@section('title', 'Sign in')

@section('content')
    <h2 class="text-2xl font-semibold tracking-tight text-ksg-ink">Welcome Back</h2>
    <p class="mt-2 text-[15px] text-neutral-600">
        Sign in using your registered institutional email address.
    </p>

    @if (session('status'))
        <div class="mt-6 rounded-lg border border-ksg-green/20 bg-ksg-green-50 px-4 py-3 text-sm text-ksg-green" role="status">
            {{ session('status') }}
        </div>
    @endif

    <form method="POST" action="{{ route('login.store') }}" class="mt-8 space-y-6" novalidate
          onsubmit="this.querySelector('button[type=submit]').disabled = true">
        @csrf

        <div>
            <label for="email" class="ksg-label">Institutional Email Address</label>
            <input id="email" name="email" type="email" required autofocus
                   autocomplete="email" inputmode="email" maxlength="255"
                   value="{{ old('email') }}"
                   placeholder="Enter your registered KSG email address"
                   class="ksg-input mt-2"
                   @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            @error('email')
                <p id="email-error" class="mt-2 text-sm text-red-700" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="ksg-btn-primary w-full py-3 text-[15px]">
            Continue
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M3 10a.75.75 0 01.75-.75h10.64l-3.97-3.97a.75.75 0 111.06-1.06l5.25 5.25a.75.75 0 010 1.06l-5.25 5.25a.75.75 0 11-1.06-1.06l3.97-3.97H3.75A.75.75 0 013 10z" clip-rule="evenodd"/>
            </svg>
        </button>
    </form>

    <x-security-notice class="mt-8">
        A one-time verification code will be sent to your email. KSG staff will never ask you to share this code.
    </x-security-notice>

    <p class="mt-6 text-center text-xs text-neutral-500">
        Need access? Contact ICT support at
        <a href="mailto:{{ config('ksg.support_email') }}" class="ksg-link">{{ config('ksg.support_email') }}</a>
    </p>
@endsection
