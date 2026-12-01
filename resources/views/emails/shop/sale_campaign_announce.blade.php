@component('mail::message')
# {{ $d['title'] }}

@if(!empty($d['name']))
{{ $l['hi'] }} {{ $d['name'] }},
@endif

{{ $l['coming'] }}

@component('mail::panel')
@if($pct > 0)
<p style="font-size:28px;font-weight:700;margin:0 0 6px;">{{ sprintf($l['upto'], $pct) }}</p>
@endif
**{{ $l['when'] }}:** {{ $dates }}

@if(!empty($d['description']))
{{ $d['description'] }}
@endif
@endcomponent

{{ $l['tip'] }}

@component('mail::button', ['url' => $d['url']])
{{ $l['open'] }}
@endcomponent

<p style="font-size:13px;color:#87939b;">{{ $l['why'] }} <a href="{{ $d['manage_url'] }}" style="color:#87939b;text-decoration:underline;">{{ $l['manage'] }}</a>@if(!empty($d['unsubscribe_url'])) · <a href="{{ $d['unsubscribe_url'] }}" style="color:#87939b;text-decoration:underline;">{{ $l['all_off'] }}</a>@endif</p>

{{ $l['bye'] }}<br>
{{ $l['team'] }}
@endcomponent
