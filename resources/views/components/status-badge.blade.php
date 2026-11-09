@props(['status', 'locked' => false, 'late' => false])
<span class="inline-flex flex-wrap items-center gap-1">
    <span class="ksg-badge {{ $status->badge() }}">{{ $status->label() }}</span>
    @if ($locked && $status !== \App\Enums\RecordStatus::Locked)
        <span class="ksg-badge bg-ksg-brown-50 text-ksg-brown ring-ksg-brown/30" title="Locked after the reporting deadline">
            <svg class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 00-4.5 4.5V9H5a2 2 0 00-2 2v6a2 2 0 002 2h10a2 2 0 002-2v-6a2 2 0 00-2-2h-.5V5.5A4.5 4.5 0 0010 1zm3 8V5.5a3 3 0 10-6 0V9h6z" clip-rule="evenodd"/></svg>
            Locked
        </span>
    @endif
    @if ($late)
        <span class="ksg-badge bg-amber-50 text-amber-800 ring-amber-300">Late</span>
    @endif
</span>
