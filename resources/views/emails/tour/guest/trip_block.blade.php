{{-- Trip summary for the guest mails: the tour card, then dates / group / meeting point / guide.
     $d = TourGuestMailService::data(). No indented lines: markdown. --}}
@if(!empty($d['tour_card']))
@include('emails.tour.partials.tour_card', ['tour' => $d['tour_card']])
@endif
@component('mail::panel')
@if(empty($d['tour_card']))
**{{ $d['l']['tour'] }}:** {{ $d['tour'] }}<br>
@endif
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
