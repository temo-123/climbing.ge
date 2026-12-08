{{-- Rental gear + money table. $d = RentalMailService::data(). No indented lines: markdown. --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;margin:16px 0;border-collapse:separate;border:1px solid #e3ded4;border-radius:12px;background:#ffffff;font-size:14px;color:#15212b;">
<tr>
<th align="left" style="padding:10px 12px;border-bottom:1px solid #efebe3;color:#56646e;font-size:12px;text-transform:uppercase;">{{ $d['l']['gear'] }}</th>
<th align="right" style="padding:10px 6px;border-bottom:1px solid #efebe3;color:#56646e;font-size:12px;text-transform:uppercase;">{{ $d['l']['qty'] }}</th>
<th align="right" style="padding:10px 12px;border-bottom:1px solid #efebe3;color:#56646e;font-size:12px;text-transform:uppercase;">{{ $d['l']['line_total'] }}</th>
</tr>
@foreach($d['items'] as $it)
<tr>
<td style="padding:9px 12px;border-bottom:1px solid #efebe3;"><strong>{{ $it['name'] }}</strong><br><span style="color:#56646e;">{{ $it['quantity'] }} × {{ $it['unit'] }}</span>@if($it['returned'] && $it['out']) <span style="color:#1f7a4d;">· {{ $it['returned'] }} {{ $d['l']['back'] }}</span>@endif @if($it['out'] && $d['status'] === 'active' && ($it['returned'] || $it['lost'])) <span style="color:#b26a00;">· {{ $it['out'] }} {{ $d['l']['out'] }}</span>@endif @if($it['lost']) <span style="color:#d9363e;">· {{ $it['lost'] }} {{ $d['l']['lost'] }}</span>@endif</td>
<td align="right" style="padding:9px 6px;border-bottom:1px solid #efebe3;">{{ $it['quantity'] }}</td>
<td align="right" style="padding:9px 12px;border-bottom:1px solid #efebe3;white-space:nowrap;">{{ $it['total'] }}</td>
</tr>
@endforeach
<tr><td colspan="3" style="padding:8px 12px 12px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;font-size:14px;color:#56646e;">
@if($d['discount'])
<tr><td style="padding:3px 0;">{{ $d['l']['subtotal'] }}</td><td align="right" style="padding:3px 0;">{{ $d['subtotal'] }}</td></tr>
<tr><td style="padding:3px 0;">{{ $d['l']['discount'] }}</td><td align="right" style="padding:3px 0;color:#1f7a4d;">{{ $d['discount'] }}</td></tr>
@endif
<tr><td style="padding:3px 0;font-weight:700;color:#15212b;">{{ $d['l']['total'] }}</td><td align="right" style="padding:3px 0;font-weight:700;color:#15212b;">{{ $d['total'] }}</td></tr>
@if($d['late_fee'])
<tr><td style="padding:3px 0;">{{ $d['l']['late_fee'] }}</td><td align="right" style="padding:3px 0;">{{ $d['late_fee'] }}</td></tr>
@endif
@if($d['damage'])
<tr><td style="padding:3px 0;">{{ $d['l']['damage'] }}</td><td align="right" style="padding:3px 0;">{{ $d['damage'] }}</td></tr>
@endif
@if($d['has_extra'])
<tr><td style="padding:6px 0 0;font-size:16px;font-weight:700;color:#15212b;">{{ $d['l']['grand_total'] }}</td><td align="right" style="padding:6px 0 0;font-size:16px;font-weight:700;color:#15212b;">{{ $d['grand_total'] }}</td></tr>
@endif
@if($d['deposit'])
<tr><td style="padding:3px 0;">{{ $d['l']['deposit'] }}</td><td align="right" style="padding:3px 0;">{{ $d['deposit'] }}</td></tr>
@endif
@if($d['deposit_kept'])
<tr><td style="padding:3px 0;">{{ $d['l']['deposit_kept'] }}</td><td align="right" style="padding:3px 0;">{{ $d['deposit_kept'] }}</td></tr>
@endif
<tr><td colspan="2" style="padding:6px 0 0;font-weight:700;color:{{ $d['paid'] ? '#1f7a4d' : '#b26a00' }};">{{ $d['paid'] ? $d['l']['paid'] : $d['l']['unpaid'] }}</td></tr>
</table></td></tr>
</table>
