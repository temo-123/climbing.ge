@component('mail::message')
# {{ $title }}

{{ $d['l']['hi'] }}{{ $d['name'] ? ' ' . $d['name'] : '' }}! {{ $intro }}

@component('mail::panel')
**{{ $d['l']['from'] }}:** {{ $d['start'] }}<br>
**{{ $d['l']['due'] }}:** {{ $d['due'] }}<br>
@if($d['returned'])
**{{ $d['l']['returned'] }}:** {{ $d['returned'] }}<br>
@endif
**{{ $d['l']['where'] }}:** {{ $d['place'] }}
@endcomponent

@include('emails.rental.partials.lines', ['d' => $d])

**{{ $d['l']['terms_title'] }}**

@foreach($d['l']['terms'] as $t)
- {{ $t }}
@endforeach

@if($d['phone'])
{{ $d['l']['call'] }}: {{ $d['phone'] }}
@endif

{{ $d['l']['bye'] }}<br>
{{ $d['l']['team'] }}
@endcomponent
