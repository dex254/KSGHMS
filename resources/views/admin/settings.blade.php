@extends('layouts.app')
@section('title', 'System Settings')
@section('breadcrumbs')<x-crumb>System Settings</x-crumb>@endsection
@section('content')
    <x-page-header title="System Settings" subtitle="Operational rules applied across all campuses. Changes are recorded in the audit log.">
        <x-slot:actions><a href="{{ route('admin.categories.index') }}" class="ksg-btn-secondary">Operational categories</a></x-slot:actions>
    </x-page-header>
    <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-5">
        @csrf @method('PUT')
        <x-form-section title="Reporting deadline and record locking" description="A record for a reporting date is locked automatically at the deadline. Submissions after it are marked late.">
            <div class="grid gap-5 sm:grid-cols-3">
                <x-field type="number" name="deadline_days_after" label="Days after the reporting date" required :value="$settings['records.deadline_days_after']" help="0 = same day, 1 = next day" />
                <x-field type="time" name="deadline_time" label="Deadline time" required :value="$settings['records.deadline_time']" help="Africa/Nairobi" />
                <div class="rounded-xl bg-ksg-cream px-4 py-3 text-sm">Example: a report for <strong>{{ today()->format('j M') }}</strong> locks on <strong>{{ app(\App\Services\Records\RecordDeadline::class)->for(today())->format('j M Y \a\t H:i') }}</strong>.</div>
            </div>
        </x-form-section>
        <x-form-section title="Approval requirements" description="When enabled, submitted records are flagged for approval by management.">
            <div class="flex flex-wrap gap-6">
                @foreach (\App\Enums\OperationalModule::cases() as $m)
                    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="approval_{{ $m->value }}" value="0"><input type="checkbox" name="approval_{{ $m->value }}" value="1" @checked($settings['approval.'.$m->value]) class="rounded border-neutral-300 text-ksg-green">{{ $m->label() }} requires approval</label>
                @endforeach
            </div>
        </x-form-section>
        <x-form-section title="Pricing" description="Amounts are calculated from the campus prices and fixed when a record is submitted.">
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="require_prices" value="0"><input type="checkbox" name="require_prices" value="1" @checked($settings['pricing.require_for_submission']) class="rounded border-neutral-300 text-ksg-green">Require approved campus prices before a record can be submitted</label>
        </x-form-section>
        <x-form-section title="Reminders and distribution">
            <div class="grid gap-5 sm:grid-cols-3">
                <x-field type="time" name="catering_time" label="Daily catering reminder time" required :value="$settings['reminders.catering_time']" help="Sent only to campuses that have not yet submitted." />
                <x-field type="number" name="max_delivery_attempts" label="Report delivery attempts" required :value="$settings['reports.max_delivery_attempts']" help="Before a delivery is marked as failed." />
                <label class="flex items-center gap-2 pt-7 text-sm"><input type="hidden" name="escalate_missing" value="0"><input type="checkbox" name="escalate_missing" value="1" @checked($settings['reminders.escalate_missing']) class="rounded border-neutral-300 text-ksg-green">Escalate outstanding catering reports to management</label>
            </div>
            <p class="mt-4 text-xs text-neutral-500">The 08:00 daily reports are configured in the <a class="ksg-link" href="{{ route('scheduler.index') }}">Report Scheduler</a>.</p>
        </x-form-section>
        <button class="ksg-btn-primary">Save settings</button>
    </form>
@endsection
