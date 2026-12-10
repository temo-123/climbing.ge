<?php

namespace App\Services;

use App\Models\Shop\Tour;
use App\Models\Shop\Tour_category;
use App\Models\Shop\Tour_reservation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tour cards for the mails (docs/FUNCTIONS_DOCS/global/mail_design.md#tour-cards), the tour
 * twin of MailProductService: photo, name, category, location / duration, "from" price, link.
 * Partials: emails/tour/partials/tour_card (one big card — every reservation mail) and
 * tour_grid (several — a "new tour" or seasonal mail with tours).
 *
 * Every URL is absolute (mail clients); photos come from the shop host.
 */
class MailTourService
{
    /** https://shop.climbing.ge (+ /ka) */
    public static function shop_url(string $loc = 'us'): string
    {
        return config('app.app_ssh') . rtrim((string) config('app.shop_url'), '/') . ($loc === 'ka' ? '/ka' : '');
    }

    public static function tour_url(Tour $tour, string $loc = 'us', ?string $utm = null): string
    {
        $url = self::shop_url($loc) . '/tour/' . rawurlencode((string) $tour->url_title);
        return $utm ? $url . '?' . $utm : $url;
    }

    /** first photo per tour: tour_id => absolute URL */
    public static function photos(array $tour_ids): array
    {
        $tour_ids = array_values(array_unique(array_filter(array_map('intval', $tour_ids))));
        if (!$tour_ids) return [];
        return DB::table('tour_images')->whereIn('tour_id', $tour_ids)->whereNotNull('image')->where('image', '!=', '')
            ->orderBy('id')->get(['tour_id', 'image'])->groupBy('tour_id')
            ->map(fn ($g) => self::shop_url('us') . '/images/tour_img/' . rawurlencode($g->first()->image))
            ->all();
    }

    /**
     * One tour as a card. $reservation: the trip the mail is about — adds its dates, length
     * and group as a "your trip" line.
     * @return array{title, category, place, duration, price, url, image, trip, labels}
     */
    public static function card(Tour $tour, string $loc = 'us', ?string $utm = null, ?Tour_reservation $reservation = null, ?string $image = null): array
    {
        $ka = $loc === 'ka';
        $tour->loadMissing(['us_tour:id,title,location,duration', 'ka_tour:id,title,location,duration']);
        $pick = fn ($field) => self::plain($ka
            ? (optional($tour->ka_tour)->{$field} ?: optional($tour->us_tour)->{$field})
            : (optional($tour->us_tour)->{$field} ?: optional($tour->ka_tour)->{$field}));
        $category = $tour->category_id ? Tour_category::find($tour->category_id) : null;

        return [
            'title' => $pick('title') ?: (string) $tour->url_title,
            'category' => $category ? ($ka ? ($category->ka_name ?: $category->us_name) : ($category->us_name ?: $category->ka_name)) : null,
            'place' => Str::limit($pick('location'), 60),
            'duration' => Str::limit($pick('duration'), 40),
            // "from 100 EUR" / "100 EUR-დან"
            'price' => $tour->min_price ? self::from_price(TourPriceService::format($tour->min_price, TourPriceService::currency($tour)), $loc) : null,
            'url' => self::tour_url($tour, $loc, $utm),
            'image' => $image ?? (self::photos([$tour->id])[$tour->id] ?? null),
            'trip' => $reservation ? self::trip_line($reservation, $loc) : null,
            'labels' => self::labels($loc),
        ];
    }

    /** the card for a reservation mail (null when the tour is gone) */
    public static function for_reservation(Tour_reservation $r, string $loc = 'us'): ?array
    {
        $tour = $r->tour_id ? Tour::find($r->tour_id) : null;
        if (!$tour) return null;
        try {
            return self::card($tour, $loc, null, $r);
        } catch (\Throwable $e) {
            report($e);   // a broken card never stops the mail
            return null;
        }
    }

    /** several tours (grid), photos in one query */
    public static function cards(Collection $tours, string $loc = 'us', ?string $utm = null): array
    {
        $photos = self::photos($tours->pluck('id')->all());
        return $tours->map(fn (Tour $t) => self::card($t, $loc, $utm, null, $photos[$t->id] ?? null))->values()->all();
    }

    /** "12 Jul 2026 · 2 days · 3 persons" */
    public static function trip_line(Tour_reservation $r, string $loc = 'us'): ?string
    {
        $ka = $loc === 'ka';
        $parts = [];
        if ($r->check_in) {
            $d = rescue(fn () => \Carbon\Carbon::parse($r->check_in), null, false);
            if ($d) $parts[] = $ka ? $d->format('d.m.Y') : $d->format('j M Y');
        }
        $days = (int) $r->days;
        if ($days > 0) $parts[] = $days . ' ' . ($ka ? 'დღე' : ($days === 1 ? 'day' : 'days'));
        $persons = (int) $r->persons;
        if ($persons > 0) $parts[] = $persons . ' ' . ($ka ? 'ადამიანი' : ($persons === 1 ? 'person' : 'persons'));
        return $parts ? implode(' · ', $parts) : null;
    }

    public static function from_price(string $amount, string $loc = 'us'): string
    {
        return $loc === 'ka' ? $amount . '-დან' : 'from ' . $amount;
    }

    public static function labels(string $loc = 'us'): array
    {
        $ka = $loc === 'ka';
        return [
            'view' => $ka ? 'ტურის ნახვა' : 'View tour',
            'trip' => $ka ? 'ტური' : 'Trip',
        ];
    }

    private static function plain($text): string
    {
        $plain = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $plain));
    }
}
