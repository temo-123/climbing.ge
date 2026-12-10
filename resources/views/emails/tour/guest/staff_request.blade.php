@component('mail::message')
# {{ $title }}

**{{ $r->name }}** ({{ $r->email }}{{ $r->phone ? ', ' . $r->phone : '' }}) sent a request about reservation **#{{ $r->id }}** — {{ $r->tour_title }}, {{ $dates }}, {{ $r->persons }} person(s).

@if(!empty($tour_card))
@include('emails.tour.partials.tour_card', ['tour' => $tour_card])
@endif

@component('mail::panel')
@if($req->type === 'change')
**New dates:** {{ $req->new_check_in ? \Carbon\Carbon::parse($req->new_check_in)->format('d.m.Y') : '—' }}@if($req->new_days) · {{ $req->new_days }} day(s)@endif @if($req->new_persons) · {{ $req->new_persons }} person(s)@endif<br>
@endif
{!! nl2br(e($req->message ?: '—')) !!}
@endcomponent

Answer it in the reservation's details (Requests). The guest gets your answer by e-mail.

@component('mail::button', ['url' => $url])
Open reservations
@endcomponent

The {{ config('app.name') }} team
@endcomponent
