@component('mail::message')
# {{ $l['title'] ?? 'Thanks for your request! 🙌' }}

{{ $l['got'] ?? 'We got your message — thank you for thinking of us.' }}

{{ $message }}

{{ $l['soon'] ?? 'Usually we answer within a day. If you want to add something in the meantime, just reply to this email.' }}

{{ $l['bye'] ?? 'Talk soon! 🧗' }}<br>
{{ $l['team'] ?? 'The ' . config('app.name') . ' team' }}
@endcomponent
