{{-- One tour, big: photo left; category, name, place · duration, "from" price, the trip line
     (dates · days · persons) and "View tour" right. Every tour reservation mail shows one.
     $tour: MailTourService::card() — {title, category, place, duration, price, url, image, trip, labels}
     $cta (optional link text). No indented lines: markdown. --}}
@if(!empty($tour))
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;margin:18px 0;border-collapse:separate;border:1px solid #e3ded4;border-radius:12px;background:#ffffff;">
<tr>
<td width="160" valign="top" style="width:160px;padding:14px;vertical-align:top;">
<a href="{{ $tour['url'] }}" style="display:block;text-decoration:none;">
@if(!empty($tour['image']))
<img src="{{ $tour['image'] }}" alt="{{ $tour['title'] }}" width="140" style="display:block;width:140px;height:110px;object-fit:cover;border-radius:10px;background:#f5f3ee;border:1px solid #e3ded4;">
@else
<span style="display:block;width:140px;height:110px;line-height:110px;text-align:center;border-radius:10px;background:#f5f3ee;border:1px solid #e3ded4;font-size:40px;">🏔</span>
@endif
</a>
</td>
<td valign="middle" style="padding:14px 16px 14px 0;vertical-align:middle;">
@if(!empty($tour['category']))
<span style="display:inline-block;margin-bottom:6px;padding:2px 9px;border-radius:999px;background:#e7f5ef;color:#127a55;font-size:12px;font-weight:700;">{{ $tour['category'] }}</span><br>
@endif
<a href="{{ $tour['url'] }}" style="color:#15212b;font-size:17px;font-weight:700;line-height:1.35;text-decoration:none;">{{ $tour['title'] }}</a>
@if(!empty($tour['place']) || !empty($tour['duration']))
<br><span style="font-size:14px;color:#56646e;">@if(!empty($tour['place']))📍 {{ $tour['place'] }}@endif @if(!empty($tour['place']) && !empty($tour['duration']))· @endif @if(!empty($tour['duration']))⏱ {{ $tour['duration'] }}@endif</span>
@endif
@if(!empty($tour['trip']))
<br><span style="display:inline-block;margin-top:8px;padding:4px 10px;border-radius:8px;background:#f5f3ee;font-size:14px;color:#15212b;"><strong>{{ $tour['labels']['trip'] }}:</strong> {{ $tour['trip'] }}</span>
@endif
@if(!empty($tour['price']))
<br><span style="display:inline-block;margin-top:8px;font-size:16px;color:#15212b;font-weight:700;">{{ $tour['price'] }}</span>
@endif
<br><a href="{{ $tour['url'] }}" style="display:inline-block;margin-top:10px;color:#18a06f;font-size:14px;font-weight:700;text-decoration:none;">{{ $cta ?? $tour['labels']['view'] }} →</a>
</td>
</tr>
</table>
@endif
