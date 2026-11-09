<x-mail::message>
# {{ $scheduleName }}

Dear {{ $recipientName }},

Please find attached the {{ strtolower($scheduleName) }} for **{{ $periodLabel }}**, generated automatically by the {{ config('ksg.system_short_name') }}.

<x-mail::table>
| Report | Format |
| :----- | :----: |
@foreach ($reports as $report)
| {{ $report->title }} | {{ strtoupper($report->format) }} |
@endforeach
</x-mail::table>

You can also open these reports in the system under **Reports → Report Scheduler**.

Regards,<br>
{{ config('ksg.institution') }}
</x-mail::message>
