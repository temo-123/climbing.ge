@component('mail::message')
# {{ $l['title'] }}

{{ $l['got_it'] }}

{{ $l['step'] }}

@include('emails.shop.partials.order_lines', ['lines' => $lines ?? null])

@component('mail::button', ['url' => $action_url, 'color' => 'success'])
{{ $l['button'] }}
@endcomponent

{{ $l['after'] }}

<p style="font-size:13px;color:#87939b;">{{ $l['not_you'] }}</p>

{{ $l['bye'] }}<br>
{{ $l['team'] }}
@endcomponent
