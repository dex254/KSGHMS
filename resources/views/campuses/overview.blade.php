@extends('layouts.app')
@section('title', $title)
@section('breadcrumbs')<x-crumb>{{ $title }}</x-crumb>@endsection
@section('content')
    <x-page-header :title="$title" subtitle="Today's submission status and the last 7 days' reporting compliance for each campus." />
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($campuses as $campus)
            @php $w = $week['by_campus'][$campus->id] ?? null; @endphp
            <a href="{{ route('campuses.show', $campus) }}" class="ksg-card block p-5 transition hover:border-ksg-green/40 hover:shadow-md">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-ksg-brown">{{ $campus->code }}</p>
                        <h2 class="mt-1 font-semibold">{{ $campus->name }}</h2>
                        <p class="text-sm text-neutral-500">{{ $campus->location ?? '—' }}</p>
                    </div>
                    @unless ($campus->is_active)<span class="ksg-badge bg-neutral-100 text-neutral-600 ring-neutral-300">Inactive</span>@endunless
                </div>
                <div class="mt-4 flex flex-wrap gap-2">
                    @foreach (\App\Enums\OperationalModule::cases() as $m)
                        @php $status = $today['cells'][$campus->id][$m->value][today()->toDateString()] ?? null; @endphp
                        @if ($status && $status !== \App\Enums\ComplianceStatus::NotApplicable)
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-neutral-50 px-2.5 py-1 text-xs ring-1 ring-neutral-200"><x-compliance-dot :indicator="$status->indicator()" />{{ $m->label() }}: {{ $status->label() }}</span>
                        @endif
                    @endforeach
                </div>
                <p class="mt-4 text-sm">7-day compliance: <x-compliance-dot :indicator="$w['indicator'] ?? 'grey'" :label="($w['percentage'] ?? null) === null ? 'n/a' : $w['percentage'].'%'" />
                    @if ($w && $w['missing'])<span class="text-red-700"> · {{ $w['missing'] }} missing</span>@endif</p>
            </a>
        @endforeach
    </div>
@endsection
