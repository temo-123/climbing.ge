@component('mail::message')
# {{ $data['heading'] ?? 'Something new for you 🏔' }}

Hi,

{{ $data['text'] }}

@if(!empty($data['product']))
@include('emails.shop.partials.product_card', ['product' => $data['product'], 'cta' => $data['product_cta'] ?? null])
@endif
@if(!empty($data['tour']))
@include('emails.tour.partials.tour_card', ['tour' => $data['tour']])
@endif

@component('mail::button', ['url' => $data['url']])
Take a look
@endcomponent

<p style="font-size:13px;color:#87939b;">You get these emails because you asked to be notified. Too many? <a href="{{ $manage_url }}" style="color:#87939b;text-decoration:underline;">Choose which alerts you get</a>@if(!empty($unsubscribe_url)) or <a href="{{ $unsubscribe_url }}" style="color:#87939b;text-decoration:underline;">unsubscribe from all</a>@endif.</p>

See you in the mountains! 🧗<br>
The {{ config('app.name') }} team
@endcomponent
