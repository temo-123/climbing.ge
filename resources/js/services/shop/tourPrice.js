// Tour price calculator — same rule as App\Services\TourPriceService::quote()
// (docs/FUNCTIONS_DOCS/shop/tour_price_calculator.md). Used for the live preview in
// the tour page form and the admin Prices tab; the server recalculates on save.

export const CURRENCY_SYMBOLS = { GEL: '₾', USD: '$', EUR: '€' };

// rules: [{ days, persons_min, persons_max (null = and more), price, price_type,
//           transfer_price (per person, null = not set, 0 = free) }]
// with_transfer: the guest takes the transfer from Tbilisi → its price is part of the total
export function quote_price(rules, days, persons, with_transfer = false) {
    days = parseInt(days, 10);
    persons = parseInt(persons, 10);
    if (!days || !persons || !Array.isArray(rules)) return null;
    const width = r => (r.persons_max === null || r.persons_max === undefined || r.persons_max === '') ? Infinity : r.persons_max - r.persons_min;
    const match = rules
        .filter(r => Number(r.days) === days
            && persons >= Number(r.persons_min)
            && (r.persons_max === null || r.persons_max === undefined || r.persons_max === '' || persons <= Number(r.persons_max)))
        .sort((a, b) => width(a) - width(b))[0];
    if (!match) return null;
    const price = Number(match.price);
    const base = match.price_type === 'per_group' ? price : price * persons;
    const has_transfer = match.transfer_price !== null && match.transfer_price !== undefined && match.transfer_price !== '';
    const tour_total = Math.round(base * 100) / 100;
    const transfer_total = with_transfer && has_transfer ? Math.round(Number(match.transfer_price) * persons * 100) / 100 : null;
    const total = tour_total + (transfer_total || 0);
    return {
        days, persons,
        price_type: match.price_type,
        unit_price: price,
        tour_total,
        // the rule's price (also when the guest hasn't chosen the transfer)
        transfer_price: has_transfer ? Number(match.transfer_price) : null,
        transfer_total,
        total: Math.round(total * 100) / 100,
        per_person: Math.round((total / persons) * 100) / 100,
        persons_min: match.persons_min,
        persons_max: match.persons_max,
    };
}

// 1200 → "1 200 ₾"
export function money(value, currency = 'EUR') {
    if (value === null || value === undefined || value === '' || isNaN(value)) return '';
    const n = Number(value);
    const text = n.toLocaleString('en-US', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 }).replace(/,/g, ' ');
    return text + ' ' + (CURRENCY_SYMBOLS[currency] || currency || '');
}

// smallest / largest group size the rules know (for the persons stepper)
export function persons_range(rules) {
    if (!Array.isArray(rules) || !rules.length) return { min: 1, max: 100 };
    const min = Math.min(...rules.map(r => Number(r.persons_min) || 1));
    const open = rules.some(r => r.persons_max === null || r.persons_max === undefined || r.persons_max === '');
    const max = open ? 100 : Math.max(...rules.map(r => Number(r.persons_max) || 1));
    return { min, max };
}

// Gear rent — same rule as App\Services\TourGearService::gear_price()
// (docs/FUNCTIONS_DOCS/shop/tour_gear.md#gear-prices): every priced, rentable item the
// guest needs × persons × days. items: [{ rentable, price | rent_price }]
// → { per_person_day, total } (total null = nothing priced)
export function gear_price(items, persons, days) {
    const sum = (Array.isArray(items) ? items : [])
        .filter(g => g && g.rentable !== false)
        .map(g => Number(g.price !== undefined ? g.price : g.rent_price) || 0)
        .filter(p => p > 0)
        .reduce((a, b) => a + b, 0);
    if (sum <= 0) return { per_person_day: 0, total: null };
    const p = Math.max(parseInt(persons, 10) || 1, 1);
    const d = Math.max(parseInt(days, 10) || 1, 1);
    return { per_person_day: Math.round(sum * 100) / 100, total: Math.round(sum * p * d * 100) / 100 };
}

// What a reservation is worth: tour price + gear rent — same as
// App\Services\TourReservationService::amount() (fee base, revenue stats).
// null = tour price on request.
export function reservation_amount(r) {
    if (!r || r.price_total === null || r.price_total === undefined || r.price_total === '') return null;
    return Math.round((Number(r.price_total) + (Number(r.gear_price_total) || 0)) * 100) / 100;
}
