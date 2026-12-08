{{-- One product, big: photo left, name / variant / price right, "View product" link.
     $product: {title, variant, url, image, price, old_price, percent} (MailProductService::product_card)
     $cta (optional link text, default "View product"). No indented lines: markdown. --}}
@if(!empty($product))
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;margin:18px 0;border-collapse:separate;border:1px solid #e3ded4;border-radius:12px;background:#ffffff;">
<tr>
<td width="140" valign="top" style="width:140px;padding:14px;vertical-align:top;">
<a href="{{ $product['url'] }}" style="display:block;text-decoration:none;">
@if(!empty($product['image']))
<img src="{{ $product['image'] }}" alt="{{ $product['title'] }}" width="120" style="display:block;width:120px;height:120px;object-fit:contain;border-radius:10px;background:#ffffff;border:1px solid #e3ded4;">
@else
<span style="display:block;width:120px;height:120px;line-height:120px;text-align:center;border-radius:10px;background:#f5f3ee;border:1px solid #e3ded4;font-size:40px;">🧗</span>
@endif
</a>
</td>
<td valign="middle" style="padding:14px 16px 14px 0;vertical-align:middle;">
<a href="{{ $product['url'] }}" style="color:#15212b;font-size:17px;font-weight:700;line-height:1.35;text-decoration:none;">{{ $product['title'] }}</a>
@if(!empty($product['variant']))
<br><span style="font-size:14px;color:#56646e;">{{ $product['variant'] }}</span>
@endif
@if(!empty($product['price']))
<br><span style="display:inline-block;margin-top:8px;font-size:18px;color:#15212b;font-weight:700;">{{ $product['price'] }}</span>@if(!empty($product['old_price'])) <s style="font-size:14px;color:#87939b;">{{ $product['old_price'] }}</s>@endif @if(!empty($product['percent']))<span style="display:inline-block;margin-left:4px;padding:2px 8px;border-radius:999px;background:#d9363e;color:#ffffff;font-size:12px;font-weight:700;vertical-align:middle;">−{{ $product['percent'] }}%</span>@endif
@endif
<br><a href="{{ $product['url'] }}" style="display:inline-block;margin-top:10px;color:#18a06f;font-size:14px;font-weight:700;text-decoration:none;">{{ $cta ?? 'View product' }} →</a>
</td>
</tr>
</table>
@endif
