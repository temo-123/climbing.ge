<?php

namespace App\Services;

use App\Models\Shop\Rental\Rental;

/**
 * Texts and data of the renter mails (receipt, "due back tomorrow", "overdue"), ka / us.
 * docs/FUNCTIONS_DOCS/shop/gear_rental.md#renter-mails
 */
class RentalMailService
{
    public static function money($v): string
    {
        return MailProductService::money($v, 'GEL');
    }

    public static function date($v, string $lang): string
    {
        if (!$v) return '—';
        $d = \Carbon\Carbon::parse($v)->timezone(config('app.timezone'));
        return $d->format('d.m.Y H:i');
    }

    /** the shop desk: the rental warehouse's address, else the company address */
    public static function place(Rental $r): string
    {
        $w = $r->warehouse;
        return trim(($w->name ?? '') . ($w && $w->address ? ', ' . $w->address : '')) ?: (string) config('company.address');
    }

    /** data for the mail templates */
    public static function data(Rental $r, string $lang): array
    {
        $ka = $lang === 'ka';
        $r->loadMissing(['items.gear', 'warehouse']);
        return [
            'ka' => $ka,
            'id' => $r->id,
            'name' => $r->name,
            'start' => self::date($r->start_at, $lang),
            'due' => self::date($r->due_at, $lang),
            'returned' => $r->returned_at ? self::date($r->returned_at, $lang) : null,
            'days' => (int) $r->days,
            'status' => $r->status,
            'place' => self::place($r),
            'phone' => (string) config('company.phone'),
            'items' => $r->items->map(fn ($i) => [
                'name' => $i->gear ? $i->gear->name_for($lang) : $i->gear_name,
                'quantity' => (int) $i->quantity,
                'returned' => (int) $i->returned_quantity,
                'lost' => (int) $i->lost_quantity,
                'out' => $i->outstanding,
                'unit' => self::money($i->unit_price),
                'total' => self::money($i->line_total),
            ])->all(),
            'subtotal' => self::money($r->subtotal),
            'discount' => (float) $r->discount > 0 ? '−' . self::money($r->discount) : null,
            'total' => self::money($r->total),
            'late_fee' => (float) $r->late_fee > 0 ? self::money($r->late_fee) : null,
            'damage' => (float) $r->damage_charge > 0 ? self::money($r->damage_charge) : null,
            'grand_total' => self::money($r->grand_total),
            'has_extra' => (float) $r->late_fee > 0 || (float) $r->damage_charge > 0,
            'deposit' => (float) $r->deposit > 0 ? self::money($r->deposit) : null,
            'deposit_kept' => (float) $r->deposit_kept > 0 ? self::money($r->deposit_kept) : null,
            'paid' => (bool) $r->paid_at,
            'l' => self::labels($lang, (int) $r->days),
        ];
    }

    public static function labels(string $lang, int $days = 1): array
    {
        $ka = $lang === 'ka';
        return [
            'hi' => $ka ? 'გამარჯობა' : 'Hi',
            'rental' => $ka ? 'ქირაობა' : 'Rental',
            'from' => $ka ? 'აღება' : 'Taken',
            'due' => $ka ? 'დაბრუნება' : 'Due back',
            'returned' => $ka ? 'დაბრუნდა' : 'Returned',
            'where' => $ka ? 'სად დავაბრუნო' : 'Where to bring it',
            'gear' => $ka ? 'აღჭურვილობა' : 'Gear',
            'qty' => $ka ? 'რაოდ.' : 'Qty',
            'period_price' => $ka ? "ფასი ($days დღე)" : "Price ($days " . ($days === 1 ? 'day' : 'days') . ')',
            'line_total' => $ka ? 'ჯამი' : 'Total',
            'subtotal' => $ka ? 'ქირა' : 'Rental',
            'discount' => $ka ? 'ფასდაკლება' : 'Discount',
            'total' => $ka ? 'სულ ქირა' : 'Rental total',
            'late_fee' => $ka ? 'დაგვიანების საფასური' : 'Late fee',
            'damage' => $ka ? 'დაზიანება / დაკარგვა' : 'Damage / lost gear',
            'grand_total' => $ka ? 'სულ გადასახდელი' : 'Total to pay',
            'deposit' => $ka ? 'დეპოზიტი' : 'Deposit',
            'deposit_kept' => $ka ? 'დეპოზიტიდან დაკავდა' : 'Kept from the deposit',
            'paid' => $ka ? '✓ გადახდილია' : '✓ Paid',
            'unpaid' => $ka ? 'გადასახდელია დაბრუნებისას' : 'To pay when you bring it back',
            'out' => $ka ? 'ჯერ არ დაბრუნებულა' : 'still out',
            'back' => $ka ? 'დაბრუნდა' : 'back',
            'lost' => $ka ? 'დაკარგული' : 'lost',
            'terms_title' => $ka ? 'პირობები' : 'Terms',
            'terms' => $ka
                ? [
                    'აღჭურვილობა დააბრუნე მაღაზიაში დაბრუნების დღემდე.',
                    'ყოველი დაგვიანებული დღე ფასდება დღიური ფასით.',
                    'დაზიანებული ან დაკარგული ნივთის ღირებულება დეპოზიტიდან იქვითება.',
                    'ქირის გაგრძელება გინდა? დაგვირეკე ან უპასუხე ამ წერილს.',
                ]
                : [
                    'Bring the gear back to the shop by the due date.',
                    'Every late day is charged at the daily price.',
                    'Damaged or lost gear is paid from the deposit.',
                    'Want to keep it longer? Call us or reply to this email.',
                ],
            'call' => $ka ? 'კითხვა გაქვს? დაგვირეკე' : 'Questions? Call us',
            'bye' => $ka ? 'კარგ ცოცვას გისურვებ! 🧗' : 'Happy climbing! 🧗',
            'team' => $ka ? config('app.name') . '-ს გუნდი' : 'The ' . config('app.name') . ' team',
        ];
    }
}
