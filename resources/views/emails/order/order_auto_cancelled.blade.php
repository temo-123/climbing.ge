@component('mail::message')
# {{ $l['title'] }}

{{ $l['hi'] }}{{ $name ? ' ' . $name : '' }}! {{ $l['intro'] }}

@include('emails.shop.partials.order_lines', ['lines' => $lines])

@component('mail::button', ['url' => $shop_url])
{{ $l['button'] }}
@endcomponent

{{ $l['bye'] }}<br>
{{ $l['team'] }}
@endcomponent
