@extends('layouts.guest')

@section('title', 'Verify sign-in')

@section('content')
    <span class="inline-flex h-11 w-11 items-center justify-center rounded-full bg-ksg-lime-50 text-ksg-brown ring-1 ring-ksg-lime/50" aria-hidden="true">
        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0l-8.69 5.4a2.25 2.25 0 01-2.37 0L2.25 6.75"/>
        </svg>
    </span>

    <h2 class="mt-5 text-2xl font-semibold tracking-tight text-ksg-ink">Check your email</h2>
    <p class="mt-2 text-[15px] text-neutral-600">
        We sent a {{ config('ksg.otp.length') }}-digit verification code to
        <span class="font-medium text-ksg-ink">{{ $maskedEmail }}</span>.
    </p>

    @if (session('status'))
        <div class="mt-6 rounded-lg border border-ksg-green/20 bg-ksg-green-50 px-4 py-3 text-sm text-ksg-green" role="status">
            {{ session('status') }}
        </div>
    @endif

    <form method="POST" action="{{ route('otp.verify') }}" class="mt-8 space-y-6" novalidate
          onsubmit="this.querySelector('button[type=submit]').disabled = true">
        @csrf

        <div>
            <label for="code" class="ksg-label">Verification Code</label>
            <input id="code" name="code" type="text" required autofocus
                   inputmode="numeric" pattern="[0-9]*" autocomplete="one-time-code"
                   maxlength="{{ config('ksg.otp.length') }}"
                   placeholder="{{ str_repeat('0', config('ksg.otp.length')) }}"
                   class="ksg-input mt-2 text-center font-mono text-2xl font-semibold tracking-[0.6em] placeholder:tracking-[0.6em] placeholder:text-neutral-300"
                   @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
            @error('code')
                <p id="code-error" class="mt-2 text-sm text-red-700" role="alert">{{ $message }}</p>
            @enderror

            <p class="mt-3 text-sm text-neutral-600" aria-live="polite">
                <span data-expiry data-seconds="{{ $expiresIn }}">
                    @if ($expiresIn > 0)
                        Code expires in <span class="font-semibold text-ksg-ink" data-expiry-clock>{{ gmdate('i:s', $expiresIn) }}</span>
                    @else
                        <span class="font-medium text-red-700">This code has expired. Request a new one below.</span>
                    @endif
                </span>
            </p>
        </div>

        <button type="submit" class="ksg-btn-primary w-full py-3 text-[15px]">Verify and Sign In</button>
    </form>

    <div class="mt-6 flex flex-col gap-3 border-t border-neutral-100 pt-6 text-sm sm:flex-row sm:items-center sm:justify-between">
        <form method="POST" action="{{ route('otp.resend') }}">
            @csrf
            @if ($resendsRemaining > 0)
                <button type="submit" class="ksg-link disabled:cursor-not-allowed disabled:text-neutral-400 disabled:no-underline"
                        data-resend data-seconds="{{ $resendIn }}" @disabled($resendIn > 0)>
                    Resend code<span data-resend-label>@if ($resendIn > 0) in {{ $resendIn }}s @endif</span>
                </button>
            @else
                <span class="text-neutral-500">Resend limit reached</span>
            @endif
        </form>

        <a href="{{ route('login') }}" class="ksg-link text-neutral-600">Use a different email</a>
    </div>

    <x-security-notice class="mt-6">
        Never share this code. If you did not try to sign in, you can safely ignore the email.
    </x-security-notice>
@endsection

@push('scripts')
<script>
    (() => {
        const code = document.getElementById('code');
        code?.addEventListener('input', () => { code.value = code.value.replace(/\D/g, ''); });

        const expiry = document.querySelector('[data-expiry]');
        const clock = document.querySelector('[data-expiry-clock]');
        let expiresIn = Number(expiry?.dataset.seconds || 0);

        const resend = document.querySelector('[data-resend]');
        const resendLabel = document.querySelector('[data-resend-label]');
        let resendIn = Number(resend?.dataset.seconds || 0);

        const fmt = s => `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;

        const tick = setInterval(() => {
            if (clock && expiresIn > 0) {
                expiresIn--;
                clock.textContent = fmt(expiresIn);
                if (expiresIn === 0) {
                    expiry.innerHTML = '<span class="font-medium text-red-700">This code has expired. Request a new one below.</span>';
                }
            }
            if (resend && resendIn > 0) {
                resendIn--;
                resendLabel.textContent = resendIn > 0 ? ` in ${resendIn}s` : '';
                resend.disabled = resendIn > 0;
            }
            if (expiresIn <= 0 && resendIn <= 0) clearInterval(tick);
        }, 1000);
    })();
</script>
@endpush
