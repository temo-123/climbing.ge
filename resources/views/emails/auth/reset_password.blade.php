@component('mail::message')
# Let's get you back in 🔑

Hi{{ !empty($name) ? ' ' . $name : '' }},

we got a request to reset the password of your climbing.ge account. Press the button below to choose a new one.

@component('mail::button', ['url' => $action_url])
Choose a new password
@endcomponent

<p style="margin:16px 0;padding:12px 16px;border-radius:8px;background:#fdecea;border:1px solid #f5c6cb;color:#8a1f2b;font-size:14px;">
⏱️ <strong>This link is valid for {{ $expire_seconds }} seconds.</strong> Please choose your new password right away — after that you'll need to request a new link.
</p>

<p style="font-size:13px;color:#87939b;">Didn't ask for this? No problem — just ignore this email and your password stays the same.</p>

The {{ config('app.name') }} team
@endcomponent
