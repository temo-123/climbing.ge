@component('mail::message')
# {{ $title }}

{{ $d['l']['hi'] }}{{ $d['name'] ? ' ' . $d['name'] : '' }}! {{ $intro }}

@include('emails.tour.guest.trip_block', ['d' => $d])

@if($d['transfer'] === 'tbilisi')
🚐 {{ $d['l']['transfer_tbilisi'] }}
@elseif($d['transfer'] === 'self')
🚗 {{ $d['l']['transfer_self'] }}
@endif

@if($d['gear_missing'])
🎒 **{{ $d['l']['gear_missing'] }}:** {{ $d['gear_missing'] }}
@endif

**{{ $d['l']['bring'] }}:**

@foreach($d['l']['bring_list'] as $item)
- {{ $item }}
@endforeach

@component('mail::button', ['url' => $d['manage_url']])
{{ $d['l']['manage'] }}
@endcomponent

<p style="font-size:13px;color:#87939b;">{{ $calendar_note }}</p>

{{ $d['l']['bye'] }}<br>
{{ $d['l']['team'] }}
@endcomponent
