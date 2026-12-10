@component('mail::message')
# {{ $title }}

{{ $d['l']['hi'] }}{{ $d['name'] ? ' ' . $d['name'] : '' }}! {{ $intro }}

@if(!empty($d['tour_card']))
@include('emails.tour.partials.tour_card', ['tour' => $d['tour_card']])
@endif

@component('mail::button', ['url' => $review_url, 'color' => 'success'])
{{ $button }}
@endcomponent

<p style="font-size:13px;color:#87939b;">{{ $note }}</p>

{{ $d['l']['bye'] }}<br>
{{ $d['l']['team'] }}
@endcomponent
