<x-mail::message>
@include('emails._logo')

# {{ $scheduleName }}

Dear {{ $recipientName }},

Please find attached the {{ strtolower($scheduleName) }} for **{{ $periodLabel }}**, generated automatically by the {{ config('ksg.system_short_name') }}.

<x-mail::table>
| Report | Format | Link |
| :----- | :----: | :--: |
@foreach ($reports as $report)
| {{ $report->title }} | {{ strtoupper($report->format) }} | [Download]({{ route('scheduler.download', $report) }}) |
@endforeach
</x-mail::table>

@if ($batch = $reports->first()?->batch)
<x-mail::button :url="route('scheduler.batch', $batch)" color="success">
View these reports in the system
</x-mail::button>
@endif

**Quick links**

@if ($first = $reports->first())
- [Submission compliance for {{ $periodLabel }}]({{ route('reports.compliance', ['period' => 'custom', 'from' => $first->period_from->toDateString(), 'to' => $first->period_to->toDateString()]) }})
@endif
- [Reports]({{ route('reports.index') }})
- [Notifications]({{ route('notifications') }})

Regards,<br>
{{ config('ksg.institution') }}
</x-mail::message>
