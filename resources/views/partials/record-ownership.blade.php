{{-- Who did what, and when: taken from the record's ownership metadata. --}}
@php
    $who = fn ($user, $at = null) => $user ? $user->name.($at ? ' · '.$at->format('j M Y, H:i') : '') : null;
@endphp
<section class="ksg-card p-5" aria-labelledby="ownership-heading">
    <h2 id="ownership-heading" class="font-semibold">Record ownership</h2>
    <dl class="mt-4 space-y-3 text-sm">
        @foreach ([
            'Reference' => $record->reference,
            'Campus' => $record->campus->name,
            'Reporting date' => $record->reporting_date->format('l j M Y'),
            'Responsible officer' => $record->responsibleStaff?->name,
            'Created by' => $who($record->creator, $record->created_at),
            'Entered by' => $who($record->enteredBy, $record->entered_at),
            'Submitted by' => $who($record->submitter, $record->submitted_at),
            'Last modified by' => $who($record->updater, $record->updater ? $record->updated_at : null),
            'Reviewed by' => $who($record->reviewer, $record->reviewed_at),
            'Approved by' => $who($record->approver, $record->approved_at),
            'Rejected by' => $who($record->rejecter, $record->rejected_at),
            'Reporting deadline' => $record->deadline()->format('j M Y, H:i'),
            'Locked' => $record->locked_at?->format('j M Y, H:i'),
            'Amended' => $record->amended_at?->format('j M Y, H:i'),
        ] as $label => $value)
            @continue($value === null && in_array($label, ['Rejected by', 'Amended'], true))
            <div class="flex justify-between gap-4 border-b border-neutral-100 pb-2 last:border-0">
                <dt class="shrink-0 text-neutral-500">{{ $label }}</dt>
                <dd class="text-right font-medium {{ $value === null ? 'text-neutral-400' : '' }}">{{ $value ?? 'Not yet' }}</dd>
            </div>
        @endforeach
    </dl>
    @if ($record->responsible_staff_id && $record->entered_by && $record->responsible_staff_id !== $record->entered_by)
        <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">Entered by {{ $record->enteredBy?->name }} on behalf of {{ $record->responsibleStaff?->name }}.</p>
    @endif
</section>
