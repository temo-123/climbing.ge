@component('mail::message')
# Someone replied to your comment 💬

Good news — {{ !empty($replier_name) ? $replier_name : 'a climber' }} answered your comment on **“{{ $article_title }}”**.

@if(!empty($comment_text))
<p style="font-size:13px;color:#87939b;margin:0 0 4px;">You wrote:</p>
<p style="font-size:14px;color:#87939b;font-style:italic;margin:0 0 14px;">“{{ $comment_text }}”</p>

@endif
@if(!empty($answer_text))
<p style="font-size:13px;color:#87939b;margin:0 0 4px;">The reply:</p>
<p style="font-size:15px;border-left:3px solid #e0e6ea;padding-left:12px;margin:0 0 18px;">{!! nl2br(e($answer_text)) !!}</p>

@endif
Hop over to see the whole thread and keep the conversation going.

@component('mail::button', ['url' => $url])
Read the reply
@endcomponent

@if(!empty($unsubscribe_url))
<p style="font-size:13px;color:#87939b;">Don't want these? <a href="{{ $manage_url }}" style="color:#87939b;text-decoration:underline;">Choose which emails you get</a> or <a href="{{ $unsubscribe_url }}" style="color:#87939b;text-decoration:underline;">unsubscribe from all</a>.</p>

@endif
See you on the crag! 🧗<br>
The {{ config('app.name') }} team
@endcomponent
