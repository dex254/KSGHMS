<x-mail::message>
@include('emails._logo')

# {{ $heading }}

Dear {{ $recipientName }},

{{ $body }}

@if ($primaryUrl)
<x-mail::button :url="$primaryUrl" color="success">
Open in the system
</x-mail::button>
@endif

@if ($links)
**Quick links**

@foreach ($links as $label => $linkUrl)
- [{{ $label }}]({{ $linkUrl }})
@endforeach
@endif

Regards,<br>
{{ config('ksg.institution') }}
</x-mail::message>
