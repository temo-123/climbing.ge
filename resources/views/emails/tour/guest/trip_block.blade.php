{{-- Trip summary for the guest mails. $d = TourGuestMailService::data(). No indented lines: markdown. --}}
@component('mail::panel')
**{{ $d['l']['tour'] }}:** {{ $d['tour'] }}<br>
**{{ $d['l']['dates'] }}:** {{ $d['dates'] }}<br>
**{{ $d['l']['persons'] }}:** {{ $d['persons'] }}
@if(!empty($d['meeting']['point']))
<br>**{{ $d['l']['meeting'] }}:** {{ $d['meeting']['point'] }}@if(!empty($d['meeting']['time'])) · {{ $d['l']['time'] }} {{ $d['meeting']['time'] }}@endif
@if(!empty($d['meeting']['map_url']))
<br><a href="{{ $d['meeting']['map_url'] }}">{{ $d['l']['map'] }} →</a>
@endif
@endif
@if(!empty($d['guide']))
<br>**{{ $d['l']['guide'] }}:** {{ $d['guide']['name'] }}@if(!empty($d['guide']['phone'])) · {{ $d['guide']['phone'] }}@endif
@endif
@endcomponent
