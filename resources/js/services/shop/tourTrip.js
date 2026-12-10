// Short labels of a reservation's trip answers for the reservation tables
// (docs/FUNCTIONS_DOCS/shop/tour_gear.md). `r` = a reservation row with gear_choice,
// gear_rent [{id, us_name, ka_name, rentable, price}], gear_price_total, transfer, climbing_experience.
import { money } from './tourPrice.js';

function gear_item_name(g, t, locale) {
    const name = (locale === 'ka' && g.ka_name) || g.us_name || '';
    return name && g.rentable === false ? name + ' (' + t('shop.tour.trip.not_for_rent') + ')' : name;
}

// "Has all the gear" / "Needs: Ice axe, Gloves (not for rent)" / "Needs gear" / ''
export function gear_label(r, t, locale) {
    if (!r || !r.gear_choice) return '';
    if (r.gear_choice === 'own') return '✓ ' + t('admin.tour_trip.has_all');
    const names = (Array.isArray(r.gear_rent) ? r.gear_rent : []).map(g => gear_item_name(g, t, locale)).filter(Boolean);
    let label = names.length ? t('admin.tour_trip.needs_list', { items: names.join(', ') }) : t('admin.tour_trip.needs_gear');
    // gear rent saved with the reservation (tour_gear.md#gear-prices)
    if (Number(r.gear_price_total) > 0) label += ' · ' + t('admin.tour_trip.gear_rent_plus', { price: money(r.gear_price_total, r.price_currency || 'EUR') });
    // "Gear prepared" mark (gear_ready_at) — the "Gear to prepare" alert
    return r.gear_ready_at ? label + ' · ' + t('admin.tour_trip.gear_prepared') : label;
}

// "Transfer from Tbilisi" / "Comes on their own" / ''
export function transfer_label(r, t) {
    return r && r.transfer ? t('admin.tour_trip.transfer_' + r.transfer + '_short') : '';
}

// "First time" / "A few times before" / "Experienced" / ''
export function experience_label(r, t) {
    return r && r.climbing_experience ? t('shop.tour.trip.exp_' + r.climbing_experience) : '';
}

// needs any gear → the table can mark the row
export function needs_gear(r) {
    return !!r && (r.gear_choice === 'rent' || r.gear_choice === 'partial');
}

function fmt_when(v) {
    if (!v) return '';
    const d = new Date(String(v).replace(' ', 'T'));
    return isNaN(d.getTime()) ? String(v) : d.toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
}

// confirmation status of a reservation (verificate, verified_at, verify_method,
// verify_sent_at, verify_sent_count):
// "✓ Confirmed · 12 Nov, 14:05 · by email" / "⏳ Waiting for the guest · mail sent 12 Nov, 10:00 · 2 times"
export function confirm_label(r, t) {
    if (!r) return '';
    const verified = Number(r.verificate) === 1 || r.verified === true;
    const parts = [];
    if (verified) {
        parts.push(t('admin.tour_trip.confirmed'));
        if (r.verified_at) parts.push(fmt_when(r.verified_at));
        if (r.verify_method) parts.push(t('admin.tour.verify_method_' + r.verify_method));
    } else {
        parts.push(t('admin.tour_trip.waiting'));
        if (r.verify_sent_at) parts.push(t('admin.tour_trip.mail_sent', { when: fmt_when(r.verify_sent_at) }));
        if (Number(r.verify_sent_count) > 1) parts.push(t('admin.tour_trip.sent_times', { n: r.verify_sent_count }));
    }
    // added by hand (tour_manual_reservations.md): "via WhatsApp"
    if (r.source) parts.push(t('admin.tour_manual.via', { source: t('admin.tour_manual.sources.' + r.source) }));
    return parts.join(' · ');
}

// ── reservation row colours (every reservation table) ─────────────────────────
// One colour per row, first rule wins:
//   finished trip, climbing.ge fee not paid → green   (fee_unpaid)
//   finished trip                            → no colour (finished)
//   not confirmed by the guest               → red     (unverified)
//   with another guide — a helper guide, who pays the fee (admin tables only) → blue (other_guide)
//   confirmed                                → yellow  (verified)
// "Finished" = marked completed, or the trip's last day (check-in + days − 1) is before today.
// Works on raw reservation rows and on the guide pages' flattened rows
// (verified / completed / commission_paid booleans).

function ymd(d) {
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
}

export function reservation_finished(r) {
    if (!r) return false;
    if (r.completed_at || r.completed === true) return true;
    const ci = String(r.check_in || '').slice(0, 10);
    if (!/^\d{4}-\d{2}-\d{2}$/.test(ci)) return false;
    const end = new Date(ci + 'T00:00');
    end.setDate(end.getDate() + Math.max(1, parseInt(r.days, 10) || 1) - 1);
    return ymd(end) < ymd(new Date());
}

export function reservation_state(r, { admin = false } = {}) {
    if (!r) return 'verified';
    // cancelled / no-show / expired (TourTripService) — grey, whatever else is true
    if (r.status) return 'closed';
    const fee = Number(r.commission_percent) > 0;
    const paid = !!r.commission_paid_at || r.commission_paid === true;
    if (reservation_finished(r)) return fee && !paid ? 'fee_unpaid' : 'finished';
    if (!(Number(r.verificate) === 1 || r.verified === true)) return 'unverified';
    if (admin && fee) return 'other_guide';
    return 'verified';
}

export const RESERVATION_ROW_CLASS = {
    unverified: 'table-danger',
    other_guide: 'table-info',
    verified: 'table-warning',
    fee_unpaid: 'table-success',
    finished: '',
    closed: 'cg-row-muted',
};

// row_marks for TabsComponent (+ the legend chips); finished rows stay plain
export function reservation_row_marks(t, { admin = false } = {}) {
    const rule = (state, label) => ({ when: row => reservation_state(row, { admin }) === state, class: RESERVATION_ROW_CLASS[state], label });
    return [
        rule('closed', t('admin.tour_trip_tools.row_closed')),
        rule('unverified', t('admin.tour_trip.row_unverified')),
        ...(admin ? [rule('other_guide', t('admin.tour_trip.row_other_guide'))] : []),
        rule('verified', t('admin.tour_trip.row_verified')),
        rule('fee_unpaid', t('admin.tour_trip.row_fee_unpaid')),
    ];
}

// class for a plain <tr> (tables not built with TabsComponent)
export function reservation_row_class(r, opts) {
    return RESERVATION_ROW_CLASS[reservation_state(r, opts)] || '';
}
