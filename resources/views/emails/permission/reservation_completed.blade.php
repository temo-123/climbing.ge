@component('mail::message')
# Your access was updated 🔑

Hi,

{{ $message }}

Log in to your account to see what's new for you.

@component('mail::button', ['url' => config('app.app_ssh', 'https://') . config('app.user_page_url', 'user.climbing.ge')])
Open my account
@endcomponent

The {{ config('app.name') }} team
@endcomponent
