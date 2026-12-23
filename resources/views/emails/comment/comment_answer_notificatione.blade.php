{{-- "Someone replied to your comment". $l: texts in the answered author's language (CommentAnswerNotification; old queued jobs without it → English). No indented lines: markdown. --}}
@php($l = ($l ?? []) + ['title' => 'Someone replied to your comment 💬', 'someone' => 'a climber', 'intro' => 'Good news — :name answered your comment on **“:title”**.', 'you_wrote' => 'You wrote:', 'reply' => 'The reply:', 'outro' => 'Hop over to see the whole thread and keep the conversation going.', 'button' => 'Read the reply', 'dont_want' => "Don't want these?", 'manage' => 'Choose which emails you get', 'or' => 'or', 'unsubscribe' => 'unsubscribe from all', 'bye' => 'See you on the crag! 🧗', 'team' => 'The ' . config('app.name') . ' team'])
@component('mail::message')
# {{ $l['title'] }}

{{ strtr($l['intro'], [':name' => !empty($replier_name) ? $replier_name : $l['someone'], ':title' => $article_title]) }}

@if(!empty($comment_text))
<p style="font-size:13px;color:#87939b;margin:0 0 4px;">{{ $l['you_wrote'] }}</p>
<p style="font-size:14px;color:#87939b;font-style:italic;margin:0 0 14px;">“{!! nl2br(e($comment_text)) !!}”</p>

@endif
@if(!empty($answer_text))
<p style="font-size:13px;color:#87939b;margin:0 0 4px;">{{ $l['reply'] }}</p>
<p style="font-size:15px;border-left:3px solid #e0e6ea;padding-left:12px;margin:0 0 18px;">{!! nl2br(e($answer_text)) !!}</p>

@endif
{{ $l['outro'] }}

@component('mail::button', ['url' => $url])
{{ $l['button'] }}
@endcomponent

@if(!empty($unsubscribe_url))
<p style="font-size:13px;color:#87939b;">{{ $l['dont_want'] }} <a href="{{ $manage_url }}" style="color:#87939b;text-decoration:underline;">{{ $l['manage'] }}</a> {{ $l['or'] }} <a href="{{ $unsubscribe_url }}" style="color:#87939b;text-decoration:underline;">{{ $l['unsubscribe'] }}</a>.</p>

@endif
{{ $l['bye'] }}<br>
{{ $l['team'] }}
@endcomponent
