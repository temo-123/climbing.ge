@component('mail::message')
# {{ $l['title'] }}

{{ $l['hi'] }}{{ $name ? ' ' . $name : '' }}! {{ sprintf($l['done'], $order_id) }}

@if(!empty($lines['items']))
@include('emails.shop.partials.order_lines', ['lines' => $lines])
@elseif(count($products))
@component('mail::panel')
@foreach($products as $p)
**{{ $p['title'] }}**@if(!empty($p['options'])) — {{ implode(', ', $p['options']) }}@endif<br>
@endforeach
@endcomponent
@endif

{{ $l['ask'] }}

@component('mail::button', ['url' => $review_url, 'color' => 'success'])
{{ $l['button'] }}
@endcomponent

<p style="font-size:13px;color:#87939b;">{{ $l['note'] }}</p>

{{ $l['bye'] }}<br>
{{ $l['team'] }}
@endcomponent
