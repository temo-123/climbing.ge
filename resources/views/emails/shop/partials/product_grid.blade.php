{{-- Product grid, 3 per row: photo, "−N%" pill, name, price + old price struck through.
     $products: [{title, url, image, price, old_price, percent}] (MailProductService / SaleCampaignService::mail_products)
     $heading (optional), $more_url + $more_text (optional "and N more →" link). No indented lines: markdown. --}}
@if(!empty($products))
@if(!empty($heading))
<p style="margin:22px 0 4px;font-size:18px;font-weight:700;color:#15212b;text-align:center;">{{ $heading }}</p>
@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;margin:0 0 8px;border-collapse:collapse;">
@foreach(array_chunk($products, 3) as $row)
<tr>
@foreach($row as $p)
<td width="33%" valign="top" align="center" style="width:33%;padding:12px 6px;text-align:center;vertical-align:top;">
<a href="{{ $p['url'] }}" style="display:block;text-decoration:none;">
@if(!empty($p['image']))
<img src="{{ $p['image'] }}" alt="{{ $p['title'] }}" width="150" style="display:block;width:100%;max-width:150px;height:150px;margin:0 auto;object-fit:contain;border-radius:10px;background:#ffffff;border:1px solid #e3ded4;">
@else
<span style="display:block;max-width:150px;height:150px;line-height:150px;margin:0 auto;border-radius:10px;background:#f5f3ee;border:1px solid #e3ded4;font-size:40px;">🧗</span>
@endif
</a>
@if(!empty($p['percent']))
<span style="display:inline-block;margin:8px 0 4px;padding:2px 8px;border-radius:999px;background:#d9363e;color:#ffffff;font-size:12px;font-weight:700;">−{{ $p['percent'] }}%</span><br>
@else
<span style="display:block;height:8px;line-height:8px;">&nbsp;</span>
@endif
<a href="{{ $p['url'] }}" style="color:#15212b;font-size:14px;font-weight:700;line-height:1.35;text-decoration:underline;">{{ $p['title'] }}</a><br>
@if(!empty($p['price']))
<span style="font-size:14px;color:#15212b;font-weight:700;">{{ $p['price'] }}</span>@if(!empty($p['old_price'])) <s style="font-size:13px;color:#87939b;">{{ $p['old_price'] }}</s>@endif
@endif
</td>
@endforeach
@for($i = count($row); $i < 3; $i++)
<td width="33%" style="width:33%;"></td>
@endfor
</tr>
@endforeach
</table>
@if(!empty($more_url) && !empty($more_text))
<p style="margin:0 0 18px;text-align:center;"><a href="{{ $more_url }}" style="color:#18a06f;font-weight:700;text-decoration:none;">{{ $more_text }}</a></p>
@endif
@endif
