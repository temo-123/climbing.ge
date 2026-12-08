@component('mail::message')
# {{ $title }}

{{ $d['l']['hi'] }}{{ $d['name'] ? ' ' . $d['name'] : '' }}! {{ $intro }}

@component('mail::panel')
**{{ $d['l']['due'] }}:** {{ $d['due'] }}<br>
**{{ $d['l']['where'] }}:** {{ $d['place'] }}
@endcomponent

@include('emails.rental.partials.lines', ['d' => $d])

{{ $outro }}

@if($d['phone'])
{{ $d['l']['call'] }}: {{ $d['phone'] }}
@endif

{{ $d['l']['bye'] }}<br>
{{ $d['l']['team'] }}
@endcomponent
