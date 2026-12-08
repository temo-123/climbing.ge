@component('mail::message')
# {{ $l['title'] }}

{{ sprintf($l['intro'], $order_id) }}

@component('mail::panel')
**{{ $l['status'] }}:** {{ $status }}<br>
**{{ $l['updated'] }}:** {{ $data_time }}
@endcomponent

@include('emails.shop.partials.order_lines', ['lines' => $lines ?? null])

{{ $l['details'] }}

@component('mail::button', ['url' => $action_url])
{{ $l['button'] }}
@endcomponent

{{ $l['question'] }}

{{ $l['bye'] }}<br>
{{ $l['team'] }}
@endcomponent
