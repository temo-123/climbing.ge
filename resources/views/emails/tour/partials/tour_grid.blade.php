{{-- Several tours, 2 per row: photo, category pill, name, place, "from" price.
     For mails about more than one tour (seasonal campaign with tours); one tour → tour_card.
     $tours: MailTourService::cards() / card(); $heading, $more_url + $more_text optional. No indented lines: markdown. --}}
@if(!empty($tours))
@if(!empty($heading))
<p style="margin:22px 0 4px;font-size:18px;font-weight:700;color:#15212b;text-align:center;">{{ $heading }}</p>
@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;margin:0 0 8px;border-collapse:collapse;">
@foreach(array_chunk($tours, 2) as $row)
<tr>
@foreach($row as $t)
<td width="50%" valign="top" style="width:50%;padding:10px 6px;vertical-align:top;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:separate;border:1px solid #e3ded4;border-radius:12px;background:#ffffff;">
<tr><td style="padding:0;">
<a href="{{ $t['url'] }}" style="display:block;text-decoration:none;">
@if(!empty($t['image']))
<img src="{{ $t['image'] }}" alt="{{ $t['title'] }}" width="250" style="display:block;width:100%;max-width:100%;height:140px;object-fit:cover;border-radius:12px 12px 0 0;background:#f5f3ee;">
@else
<span style="display:block;height:140px;line-height:140px;text-align:center;border-radius:12px 12px 0 0;background:#f5f3ee;font-size:40px;">🏔</span>
@endif
</a>
</td></tr>
<tr><td style="padding:10px 12px 12px;">
@if(!empty($t['category']))
<span style="display:inline-block;margin-bottom:4px;padding:2px 8px;border-radius:999px;background:#e7f5ef;color:#127a55;font-size:11px;font-weight:700;">{{ $t['category'] }}</span><br>
@endif
<a href="{{ $t['url'] }}" style="color:#15212b;font-size:15px;font-weight:700;line-height:1.35;text-decoration:none;">{{ $t['title'] }}</a>
@if(!empty($t['place']))
<br><span style="font-size:13px;color:#56646e;">📍 {{ $t['place'] }}</span>
@endif
@if(!empty($t['price']))
<br><span style="display:inline-block;margin-top:6px;font-size:14px;color:#15212b;font-weight:700;">{{ $t['price'] }}</span>
@endif
<br><a href="{{ $t['url'] }}" style="display:inline-block;margin-top:6px;color:#18a06f;font-size:13px;font-weight:700;text-decoration:none;">{{ $t['labels']['view'] }} →</a>
</td></tr>
</table>
</td>
@endforeach
@if(count($row) < 2)
<td width="50%" style="width:50%;"></td>
@endif
</tr>
@endforeach
</table>
@if(!empty($more_url) && !empty($more_text))
<p style="margin:0 0 18px;text-align:center;"><a href="{{ $more_url }}" style="color:#18a06f;font-weight:700;text-decoration:none;">{{ $more_text }}</a></p>
@endif
@endif
