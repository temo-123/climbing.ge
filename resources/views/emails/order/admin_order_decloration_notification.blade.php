@component('mail::message')
# New order 🛒

**{{ $name }} {{ $surname }}** (user #{{ $user_id }}) just placed an order{{ !empty($order_id) ? ' #' . $order_id : '' }}. Let's get it packed and on its way!

@include('emails.shop.partials.order_lines', ['lines' => $lines ?? null])

@component('mail::button', ['url' => $action_url, 'color' => 'success'])
Open orders
@endcomponent

Have a good day! ☀️<br>
The {{ config('app.name') }} team
@endcomponent
