@component('mail::message')
# {{ $title }}

{{ $d['l']['hi'] }}{{ $d['name'] ? ' ' . $d['name'] : '' }}! {{ $intro }}

@include('emails.tour.guest.trip_block', ['d' => $d])

@if(!empty($quote))
@component('mail::panel')
{!! nl2br(e($quote)) !!}
@endcomponent
@endif

@if(!empty($button_url))
@component('mail::button', ['url' => $button_url])
{{ $button }}
@endcomponent
@endif

{{ $d['l']['bye'] }}<br>
{{ $d['l']['team'] }}
@endcomponent
