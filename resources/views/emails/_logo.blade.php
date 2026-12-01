{{-- Embedded inline so it shows even when the app is not publicly reachable. Keep unindented: this is also included in Markdown mail. --}}
@php($logoPath = public_path(config('ksg.logo')))
@if (is_file($logoPath))
<img src="{{ isset($message) ? $message->embed($logoPath) : asset(config('ksg.logo')) }}" alt="{{ config('ksg.institution') }} logo" height="56" style="display:block;height:56px;width:auto;margin:0 0 16px;border:0;">
@endif
