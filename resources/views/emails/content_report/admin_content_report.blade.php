@component('mail::message')
# Something was reported 🚩

Hi team,

someone reported a **{{ $type_name }}** on climbing.ge. Apple asks us to act on reports within 24 hours, so please take a look soon.

@component('mail::panel')
**Content:** {{ $type_name }} #{{ $info['content_id'] }}<br>
**Reason:** {{ str_replace('_', ' ', $info['reason']) }}<br>
@if($info['author'])
**Author:** {{ $info['author'] }}<br>
@endif
**Reported by:** {{ $info['reporter'] }}
@endcomponent

@if($info['excerpt'])
## The content
{{ $info['excerpt'] }}

@endif
@if($info['details'])
## Reporter's note
{{ $info['details'] }}

@endif
@if($info['content_url'])
[See it on the website]({{ $info['content_url'] }})

@endif
@component('mail::button', ['url' => $info['admin_url']])
Open the reports
@endcomponent

Thanks for keeping climbing.ge friendly! 🙌<br>
The {{ config('app.name') }} team
@endcomponent
