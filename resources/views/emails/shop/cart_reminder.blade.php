@component('mail::message')
# {{ $l['title'] }}

{{ $l['hi'] }}{{ $name ? ' ' . $name : '' }}! {{ $l['intro'] }}

@include('emails.shop.partials.product_grid', ['products' => $products, 'heading' => null])

@component('mail::button', ['url' => $cart_url])
{{ $l['button'] }}
@endcomponent

<p style="font-size:13px;color:#87939b;">{{ $l['note'] }}@if($unsubscribe_url) · <a href="{{ $unsubscribe_url }}" style="color:#87939b;">{{ $l['unsubscribe'] }}</a>@endif</p>

{{ $l['bye'] }}<br>
{{ $l['team'] }}
@endcomponent
