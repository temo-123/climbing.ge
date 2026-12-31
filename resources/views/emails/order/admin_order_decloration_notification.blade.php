@component('mail::message')
@if(($note ?? null) === 'paid_after_cancel')
# A cancelled order was paid ⚠️

**{{ $name }} {{ $surname }}** (user #{{ $user_id }}) paid order #{{ $order_id }} online after it was cancelled. Please refund the payment in TBC, or call the buyer and reopen the order.
@else
# New order 🛒

**{{ $name }} {{ $surname }}** (user #{{ $user_id }}) just placed an order{{ !empty($order_id) ? ' #' . $order_id : '' }}. Let's get it packed and on its way!
@if(($note ?? null) === 'stock_short')

⚠️ **Check the stock first.** The payment arrived late and these items were sold meanwhile: {{ implode(', ', $short ?? []) }}.
@endif
@endif

@include('emails.shop.partials.order_lines', ['lines' => $lines ?? null])

@component('mail::button', ['url' => $action_url, 'color' => 'success'])
Open orders
@endcomponent

Have a good day! ☀️<br>
The {{ config('app.name') }} team
@endcomponent
