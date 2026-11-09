@extends('layouts.app')
@section('title', 'Audit Logs')
@section('breadcrumbs')<x-crumb>Audit Logs</x-crumb>@endsection
@section('content')
    <x-page-header title="Audit Logs" subtitle="Immutable record of every sign-in, data entry, submission, approval, amendment, report and access change." />
    <form method="GET" class="ksg-card mb-6 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-7">
        <div class="lg:col-span-2"><label class="ksg-label text-xs" for="a_q">Search</label><input id="a_q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Staff, reference or description" class="ksg-input mt-1 py-2"></div>
        <div><label class="ksg-label text-xs" for="a_m">Module</label><select id="a_m" name="module" class="ksg-input mt-1 py-2"><option value="">All</option>@foreach ($modules as $m)<option @selected(($filters['module'] ?? '') === $m)>{{ $m }}</option>@endforeach</select></div>
        <div><label class="ksg-label text-xs" for="a_a">Action</label><select id="a_a" name="action" class="ksg-input mt-1 py-2"><option value="">All</option>@foreach ($actions as $a)<option value="{{ $a }}" @selected(($filters['action'] ?? '') === $a)>{{ \Illuminate\Support\Str::headline($a) }}</option>@endforeach</select></div>
        <div><label class="ksg-label text-xs" for="a_c">Campus</label><select id="a_c" name="campus_id" class="ksg-input mt-1 py-2"><option value="">All</option>@foreach ($campuses as $c)<option value="{{ $c->id }}" @selected((int) ($filters['campus_id'] ?? 0) === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        <div><label class="ksg-label text-xs" for="a_f">From</label><input id="a_f" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="ksg-input mt-1 py-2"></div>
        <div><label class="ksg-label text-xs" for="a_t">To</label><input id="a_t" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="ksg-input mt-1 py-2"></div>
        <div class="flex items-end gap-2 lg:col-span-7"><button class="ksg-btn-primary">Filter</button><a href="{{ route('admin.audit.index') }}" class="ksg-btn-secondary">Reset</a></div>
    </form>
    <section class="ksg-card">
        <div class="ksg-table-wrap">
            <table class="ksg-table">
                <thead><tr><th>Date and time</th><th>Staff</th><th>Action</th><th>Module</th><th>Record</th><th>Campus</th><th>Description</th><th>IP</th></tr></thead>
                <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td class="whitespace-nowrap tabular-nums"><a class="ksg-link" href="{{ route('admin.audit.show', $log) }}">{{ $log->created_at->format('j M Y H:i:s') }}</a></td>
                        <td class="whitespace-nowrap">{{ $log->staff_name }}<span class="block text-[11px] text-neutral-500">{{ $log->staff_reference }}</span></td>
                        <td class="whitespace-nowrap">{{ \Illuminate\Support\Str::headline($log->action) }}</td>
                        <td>{{ $log->module }}</td>
                        <td class="whitespace-nowrap">{{ $log->record_reference ?? '—' }}</td>
                        <td class="whitespace-nowrap">{{ $log->campus?->name ?? '—' }}</td>
                        <td class="min-w-64">{{ $log->description }}</td>
                        <td class="font-mono text-xs">{{ $log->ip_address ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-empty title="No audit entries match" /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-neutral-100 px-5 py-3">{{ $logs->links() }}</div>
    </section>
@endsection
