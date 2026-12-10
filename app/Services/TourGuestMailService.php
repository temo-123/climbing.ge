<?php

namespace App\Services;

use App\Models\Shop\Tour;
use App\Models\Shop\Tour_reservation;
use Carbon\Carbon;

/**
 * Data + ka/us texts of the guest trip mails (trip reminder, review request, request
 * answer, expired) and the .ics calendar file. docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md#mails
 */
class TourGuestMailService
{
    public static function lang(Tour_reservation $r): string
    {
        return $r->lang === 'ka' ? 'ka' : 'us';
    }

    public static function date($d): string
    {
        return $d ? Carbon::parse($d)->format('d.m.Y') : '—';
    }

    /** common trip block: tour, dates, persons, meeting point, guide, manage link */
    public static function data(Tour_reservation $r): array
    {
        $lang = self::lang($r);
        $ka = $lang === 'ka';
        $tour = Tour::find($r->tour_id);
        $end = TourTripService::end_date($r);
        return [
            'ka' => $ka,
            'name' => $r->name,
            'tour' => TourTripService::tour_title($r, $lang),
            'dates' => self::date($r->check_in) . ((int) $r->days > 1 && $end ? ' – ' . self::date($end) : ''),
            'days' => (int) $r->days,
            'persons' => (int) $r->persons,
            'meeting' => TourTripService::meeting($tour, $lang),
            'guide' => (int) $r->verificate === 1 ? TourGuideService::contact($r->guide_id) : null,
            'gear_missing' => $r->gear_rent ? collect($r->gear_rent)->map(fn ($g) => ($ka && !empty($g['ka_name'])) ? $g['ka_name'] : ($g['us_name'] ?? ''))->filter()->implode(', ') : null,
            'transfer' => $r->transfer,
            'manage_url' => TourTripService::manage_url($r),
            'l' => self::labels($lang),
            // the tour card on top (emails/tour/partials/tour_card, MailTourService)
            'tour_card' => MailTourService::for_reservation($r, $lang),
        ];
    }

    public static function labels(string $lang): array
    {
        $ka = $lang === 'ka';
        return [
            'hi' => $ka ? 'გამარჯობა' : 'Hi',
            'tour' => $ka ? 'ტური' : 'Tour',
            'dates' => $ka ? 'თარიღი' : 'Dates',
            'persons' => $ka ? 'ადამიანი' : 'Persons',
            'meeting' => $ka ? 'შეხვედრის ადგილი' : 'Meeting point',
            'time' => $ka ? 'დრო' : 'Time',
            'map' => $ka ? 'რუკაზე ნახვა' : 'Open the map',
            'guide' => $ka ? 'შენი გიდი' : 'Your guide',
            'bring' => $ka ? 'არ დაგავიწყდეს' : 'Don\'t forget',
            'bring_list' => $ka
                ? ['თბილი და ქარგაუმტარი ტანსაცმელი', 'წყალი და საჭმელი დღისთვის', 'მზის სათვალე და მზისგან დამცავი კრემი', 'პირადობის მოწმობა']
                : ['Warm, windproof layers', 'Water and food for the day', 'Sunglasses and sun cream', 'Your ID / passport'],
            'gear_missing' => $ka ? 'აღჭურვილობა, რომელსაც ჩვენ მოგიმზადებთ' : 'Gear we prepare for you',
            'transfer_tbilisi' => $ka ? 'თბილისიდან ტრანსფერით მოდიხართ — გიდი დაგიკავშირდებათ აყვანის დროზე.' : 'You come with the transfer from Tbilisi — the guide will tell you the pick-up time.',
            'transfer_self' => $ka ? 'შეხვედრის ადგილზე თავად მოდიხართ.' : 'You come to the meeting point yourselves.',
            'manage' => $ka ? 'ჯავშნის ნახვა / ცვლილების მოთხოვნა' : 'See or change my reservation',
            'bye' => $ka ? 'კარგ ცოცვას გისურვებთ! 🧗' : 'See you in the mountains! 🧗',
            'team' => $ka ? config('app.name') . '-ს გუნდი' : 'The ' . config('app.name') . ' team',
        ];
    }

    /** iCalendar (all-day event over the trip days) for the trip reminder */
    public static function ics(Tour_reservation $r): ?string
    {
        if (!$r->check_in) return null;
        $lang = self::lang($r);
        $start = Carbon::parse($r->check_in)->startOfDay();
        $end = $start->copy()->addDays(max(1, (int) $r->days));   // DTEND is exclusive
        $meeting = TourTripService::meeting(Tour::find($r->tour_id), $lang);
        $esc = fn ($v) => str_replace(["\\", ";", ",", "\r\n", "\n"], ["\\\\", "\;", "\\,", "\\n", "\\n"], (string) $v);
        $desc = ($meeting && $meeting['point'] ? ($lang === 'ka' ? 'შეხვედრა: ' : 'Meeting point: ') . $meeting['point'] . ($meeting['time'] ? ' ' . $meeting['time'] : '') . "\n" : '')
            . TourTripService::manage_url($r);
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'climbing.ge';
        return implode("\r\n", [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//climbing.ge//tours//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:tour-reservation-' . $r->id . '@' . $host,
            'DTSTAMP:' . now()->utc()->format('Ymd\THis\Z'),
            'DTSTART;VALUE=DATE:' . $start->format('Ymd'),
            'DTEND;VALUE=DATE:' . $end->format('Ymd'),
            'SUMMARY:' . $esc('🧗 ' . TourTripService::tour_title($r, $lang)),
            'DESCRIPTION:' . $esc($desc),
            $meeting && $meeting['point'] ? 'LOCATION:' . $esc($meeting['point']) : 'LOCATION:Georgia',
            'END:VEVENT', 'END:VCALENDAR', '',
        ]);
    }
}
