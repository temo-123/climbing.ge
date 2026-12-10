{{-- An order's items: the ordered option's photo, name (link) + variant (+ a combination's parts, "made to order", −% pill), "2 × 59.50 ₾" (+ old price struck through), line total; then the totals.
     $lines: MailProductService::order_lines() → {items, totals}. No indented lines: markdown. --}}
@if(!empty($lines['items']))
@php($lb = ($lines['labels'] ?? []) + ['products' => 'Products', 'discount' => 'Discount', 'delivery' => 'Delivery', 'total' => 'Total', 'includes' => 'Includes', 'made_to_order' => 'Made to order'])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;margin:18px 0;border-collapse:separate;border:1px solid #e3ded4;border-radius:12px;background:#ffffff;">
@foreach($lines['items'] as $it)
<tr>
<td width="76" valign="top" style="width:76px;padding:12px 0 12px 12px;vertical-align:top;{{ $loop->last ? '' : 'border-bottom:1px solid #efebe3;' }}">
@if(!empty($it['image']))
@if(!empty($it['url']))<a href="{{ $it['url'] }}" style="text-decoration:none;">@endif<img src="{{ $it['image'] }}" alt="{{ $it['title'] }}" width="64" style="display:block;width:64px;height:64px;object-fit:contain;border-radius:8px;background:#ffffff;border:1px solid #e3ded4;">@if(!empty($it['url']))</a>@endif
@else
<span style="display:block;width:64px;height:64px;line-height:64px;text-align:center;border-radius:8px;background:#f5f3ee;border:1px solid #e3ded4;font-size:26px;">🧗</span>
@endif
</td>
<td valign="top" style="padding:12px 10px;vertical-align:top;font-size:14px;color:#15212b;{{ $loop->last ? '' : 'border-bottom:1px solid #efebe3;' }}">
@if(!empty($it['url']))<a href="{{ $it['url'] }}" style="color:#15212b;font-weight:700;text-decoration:none;">{{ $it['title'] }}</a>@else<strong>{{ $it['title'] }}</strong>@endif
@if(!empty($it['variant']))<br><span style="display:inline-block;margin-top:3px;padding:1px 8px;border-radius:6px;background:#f5f3ee;color:#15212b;font-size:13px;">{{ $it['variant'] }}</span>@endif
@if(!empty($it['parts']))<br><span style="font-size:13px;color:#56646e;">{{ $lb['includes'] }}: {{ implode(' + ', $it['parts']) }}</span>@endif
@if(!empty($it['made_to_order']))<br><span style="font-size:12px;color:#127a55;font-weight:700;">🛠 {{ $lb['made_to_order'] }}</span>@endif
<br><span style="color:#56646e;">{{ $it['quantity'] }} × {{ $it['price'] }}</span>@if(!empty($it['old_price'])) <s style="color:#87939b;">{{ $it['old_price'] }}</s>@endif @if(!empty($it['percent']))<span style="display:inline-block;padding:0 6px;border-radius:999px;background:#fde8e6;color:#c0392b;font-size:12px;font-weight:700;">−{{ $it['percent'] }}%</span>@endif
</td>
<td valign="top" align="right" style="padding:12px 12px 12px 0;vertical-align:top;text-align:right;white-space:nowrap;font-size:14px;font-weight:700;color:#15212b;{{ $loop->last ? '' : 'border-bottom:1px solid #efebe3;' }}">{{ $it['total'] }}</td>
</tr>
@endforeach
@if(!empty($lines['totals']))
<tr><td colspan="3" style="padding:0 12px 12px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;margin-top:4px;padding-top:8px;border-top:2px solid #e3ded4;font-size:14px;color:#56646e;">
<tr><td style="padding:3px 0;">{{ $lb['products'] }}</td><td align="right" style="padding:3px 0;text-align:right;">{{ $lines['totals']['subtotal'] }}</td></tr>
@if(!empty($lines['totals']['discount']))
<tr><td style="padding:3px 0;">{{ $lb['discount'] }}{{ !empty($lines['totals']['discount_percent']) ? ' (' . $lines['totals']['discount_percent'] . '%)' : '' }}</td><td align="right" style="padding:3px 0;text-align:right;color:#1f7a4d;">{{ $lines['totals']['discount'] }}</td></tr>
@endif
@if(!empty($lines['totals']['shipping']))
<tr><td style="padding:3px 0;">{{ $lb['delivery'] }}</td><td align="right" style="padding:3px 0;text-align:right;">{{ $lines['totals']['shipping'] }}</td></tr>
@endif
<tr><td style="padding:6px 0 0;font-size:16px;font-weight:700;color:#15212b;">{{ $lb['total'] }}</td><td align="right" style="padding:6px 0 0;text-align:right;font-size:16px;font-weight:700;color:#15212b;">{{ $lines['totals']['total'] }}</td></tr>
</table></td></tr>
@endif
</table>
@endif
