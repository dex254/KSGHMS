@extends('layouts.app')
@section('title', $title)
@section('breadcrumbs')<x-crumb>{{ $title }}</x-crumb>@endsection
@section('content')
    <x-page-header :title="$title" :subtitle="$intro" />

    <form method="GET" class="ksg-card mb-6 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-8">
        <div><label class="ksg-label text-xs" for="s_date">Reporting date</label><input id="s_date" type="date" name="date" value="{{ $filters['date'] ?? '' }}" class="ksg-input mt-1 py-2"></div>
        <div><label class="ksg-label text-xs" for="s_from">From</label><input id="s_from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="ksg-input mt-1 py-2"></div>
        <div><label class="ksg-label text-xs" for="s_to">To</label><input id="s_to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="ksg-input mt-1 py-2"></div>
        <div>
            <label class="ksg-label text-xs" for="s_module">Module</label>
            <select id="s_module" name="module" class="ksg-input mt-1 py-2"><option value="">All modules</option>
                @foreach (\App\Enums\OperationalModule::options() as $v => $l)<option value="{{ $v }}" @selected(($filters['module'] ?? '') === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        @if ($mode !== 'drafts')
            <div>
                <label class="ksg-label text-xs" for="s_status">Status</label>
                <select id="s_status" name="status" class="ksg-input mt-1 py-2"><option value="">All statuses</option>
                    @foreach (\App\Enums\RecordStatus::options() as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach
                </select>
            </div>
        @endif
        @if ($campusOptions->count() > 1)
            <div>
                <label class="ksg-label text-xs" for="s_campus">Campus</label>
                <select id="s_campus" name="campus_id" class="ksg-input mt-1 py-2"><option value="">All</option>
                    @foreach ($campusOptions as $c)<option value="{{ $c->id }}" @selected((int) ($filters['campus_id'] ?? 0) === $c->id)>{{ $c->name }}</option>@endforeach
                </select>
            </div>
        @endif
        @if ($staffOptions->isNotEmpty())
            <div>
                <label class="ksg-label text-xs" for="s_staff">Staff member</label>
                <select id="s_staff" name="staff_id" class="ksg-input mt-1 py-2"><option value="">Anyone</option>
                    @foreach ($staffOptions as $s)<option value="{{ $s->id }}" @selected((int) ($filters['staff_id'] ?? 0) === $s->id)>{{ $s->name }}</option>@endforeach
                </select>
            </div>
        @endif
        <div><label class="ksg-label text-xs" for="s_q">Reference</label><input id="s_q" name="q" value="{{ $filters['q'] ?? '' }}" class="ksg-input mt-1 py-2"></div>
        <div class="flex items-end gap-2"><button class="ksg-btn-primary">Filter</button><a href="{{ url()->current() }}" class="ksg-btn-secondary">Reset</a></div>
    </form>

    <section class="ksg-card">
        @if (! $rows || $rows->isEmpty())
            <x-empty title="No records found" message="Try a different filter or date range." />
        @else
            <div class="ksg-table-wrap">
                <table class="ksg-table">
                    <thead><tr>
                        <th>Reference</th><th>Campus</th><th>Date</th><th>Module</th><th>Reporting officer</th><th>Created by</th>
                        <th>Submitted by</th><th>Date submitted</th><th>Status</th><th>Approval</th><th><span class="sr-only">Actions</span></th>
                    </tr></thead>
                    <tbody>
                    @foreach ($rows as $row)
                        @php
                            $module = \App\Enums\OperationalModule::from($row->module);
                            $status = \App\Enums\RecordStatus::from($row->status);
                            $url = route($module->routePrefix().'.show', $row->id);
                            $approval = $row->approved_by ? 'Approved' : ($row->rejected_by && $status === \App\Enums\RecordStatus::Rejected ? 'Rejected' : ($approvalRequired[$row->module] ? ($status === \App\Enums\RecordStatus::Draft ? '—' : 'Pending') : 'Not required'));
                        @endphp
                        <tr>
                            <td class="whitespace-nowrap"><a class="ksg-link" href="{{ $url }}">{{ $row->reference }}</a></td>
                            <td class="whitespace-nowrap">{{ $campusNames[$row->campus_id] ?? '—' }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ \Illuminate\Support\Carbon::parse($row->reporting_date)->format('j M Y') }}</td>
                            <td>{{ $module->label() }}</td>
                            <td class="whitespace-nowrap">{{ $users[$row->responsible_staff_id]->name ?? '—' }}</td>
                            <td class="whitespace-nowrap">{{ $users[$row->created_by]->name ?? '—' }}</td>
                            <td class="whitespace-nowrap">{{ $users[$row->submitted_by]->name ?? '—' }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ $row->submitted_at ? \Illuminate\Support\Carbon::parse($row->submitted_at)->format('j M Y H:i') : '—' }}</td>
                            <td><x-status-badge :status="$status" :locked="(bool) $row->locked_at" :late="(bool) $row->is_late" /></td>
                            <td class="whitespace-nowrap text-neutral-600">{{ $approval }}</td>
                            <td class="whitespace-nowrap text-right">
                                <a href="{{ $url }}" class="ksg-link text-xs">View</a>
                                @if (in_array($status, [\App\Enums\RecordStatus::Draft, \App\Enums\RecordStatus::Rejected], true) && ! $row->locked_at)
                                    <a href="{{ route($module->routePrefix().'.edit', $row->id) }}" class="ksg-link ml-3 text-xs">{{ $status === \App\Enums\RecordStatus::Draft ? 'Continue' : 'Correct' }}</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-neutral-100 px-5 py-3">{{ $rows->links() }}</div>
        @endif
    </section>
@endsection
