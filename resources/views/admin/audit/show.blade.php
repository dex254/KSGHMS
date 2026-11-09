@extends('layouts.app')
@section('title', 'Audit entry #'.$log->id)
@section('breadcrumbs')
    <x-crumb :href="route('admin.audit.index')">Audit Logs</x-crumb>
    <x-crumb>#{{ $log->id }}</x-crumb>
@endsection
@section('content')
    <x-page-header :title="\Illuminate\Support\Str::headline($log->action)" :eyebrow="'Audit entry #'.$log->id" :subtitle="$log->description" />
    <section class="ksg-card p-5">
        <x-dl :items="[
            'Date and time' => $log->created_at->format('l j M Y, H:i:s'), 'User ID' => $log->user_id, 'Staff' => $log->staff_name, 'Staff reference' => $log->staff_reference,
            'Module' => $log->module, 'Record type' => $log->auditable_type, 'Record ID' => $log->auditable_id, 'Record reference' => $log->record_reference,
            'Campus' => $log->campus?->name, 'IP address' => $log->ip_address, 'User agent' => $log->user_agent,
        ]" />
    </section>
    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        @foreach (['Previous values' => $log->old_values, 'New values' => $log->new_values, 'Additional context' => $log->context] as $title => $values)
            <section class="ksg-card p-5">
                <h2 class="font-semibold">{{ $title }}</h2>
                @if ($values)
                    <pre class="mt-3 overflow-x-auto rounded-lg bg-ksg-cream p-3 text-xs">{{ json_encode($values, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                @else
                    <p class="mt-3 text-sm text-neutral-500">None</p>
                @endif
            </section>
        @endforeach
    </div>
@endsection
