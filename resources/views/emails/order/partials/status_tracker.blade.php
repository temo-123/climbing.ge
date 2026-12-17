{{-- Order progress bar for the status mail: OrderStatusService::tracker() → [{label, state: done|current|todo}].
     Skipped statuses still show as done. No indented lines: markdown. --}}
@if(!empty($tracker))
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;margin:16px 0 6px;border-collapse:collapse;table-layout:fixed;">
<tr>
@foreach($tracker as $step)
@php($bg = $step['state'] === 'todo' ? '#ffffff' : ($step['state'] === 'current' ? '#e0632a' : '#1f7a4d'))
@php($bar = $step['state'] === 'todo' ? '#e3ded4' : '#1f7a4d')
<td align="center" valign="top" style="padding:0 2px;text-align:center;vertical-align:top;">
<div style="height:4px;border-radius:2px;background:{{ $bar }};margin:0 0 8px;"></div>
<span style="display:inline-block;width:24px;height:24px;line-height:24px;border-radius:50%;background:{{ $bg }};border:2px solid {{ $step['state'] === 'todo' ? '#e3ded4' : $bg }};color:{{ $step['state'] === 'todo' ? '#87939b' : '#ffffff' }};font-size:13px;font-weight:700;">{{ $step['state'] === 'done' ? '✓' : $loop->iteration }}</span>
<div style="margin-top:6px;font-size:12px;line-height:1.3;color:{{ $step['state'] === 'todo' ? '#87939b' : '#15212b' }};font-weight:{{ $step['state'] === 'todo' ? '400' : '700' }};">{{ $step['label'] }}</div>
</td>
@endforeach
</tr>
</table>
@endif
