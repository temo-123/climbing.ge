@component('mail::message')
# {{ $title }}

{{ $d['l']['hi'] }}{{ $d['name'] ? ' ' . $d['name'] : '' }}! {{ $intro }}

@component('mail::button', ['url' => $review_url, 'color' => 'success'])
{{ $button }}
@endcomponent

<p style="font-size:13px;color:#87939b;">{{ $note }}</p>

{{ $d['l']['bye'] }}<br>
{{ $d['l']['team'] }}
@endcomponent
