// Rows → events for the shared booking calendar (components/user/items/calendar/
// BookingCalendarComponent.vue, docs/FRONTEND/FRONTEND.md#booking-calendar).
// An event: { id, kind, name, start: 'YYYY-MM-DD', days, count, tone, title }.

const pad = n => String(n).padStart(2, '0');
const day_of = v => {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(v || ''));
    return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null;
};
const key = d => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
const span = (a, b) => Math.max(1, Math.round((b - a) / 86400000) + 1);

// gear rentals (set_gear_rental/rentals rows): start → due (returned: → return day, overdue: → today)
//   booked (not started) info · out ok · overdue danger · returned muted · cancelled left out
export function rental_events(rows, t) {
    const now = new Date();
    return (rows || []).filter(r => r && r.status !== 'cancelled').map(r => {
        const start = day_of(r.start_at);
        if (!start) return null;
        const overdue = r.status === 'active' && (Number(r.late_days) > 0 || (r.due_at && new Date(String(r.due_at).replace(' ', 'T')) < now));
        // returned: until the return day · overdue: until today (it's still out) · else until due
        const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
        const end = overdue ? today : (day_of(r.status === 'returned' && r.returned_at ? r.returned_at : r.due_at) || start);
        const tone = r.status === 'returned' ? 'muted' : overdue ? 'danger' : r.has_started === false ? 'info' : 'ok';
        const name = r.renter || [r.name, r.surname].filter(Boolean).join(' ') || ('#' + r.id);
        return {
            id: r.id, kind: 'rental', name, start: key(start), days: span(start, end < start ? start : end),
            count: Number(r.pieces) || 0, tone,
            title: name + (r.gear_summary ? ' · ' + r.gear_summary : '') + ' · ' + t('admin.calendar.rental_' + tone),
        };
    }).filter(Boolean);
}

// tour reservations ({ id, name, tour, start, days, persons, confirmed }) for a calendar that
// also shows other kinds (Today page): kind 'tour', green confirmed / yellow waiting
export function tour_events(rows, t) {
    return (rows || []).map(r => ({
        ...r, kind: 'tour', tone: r.confirmed ? 'ok' : 'warn',
        title: (r.name || '#' + r.id) + (r.tour ? ' · ' + r.tour : '') + ' · ' + t('admin.tour_trip_tools.persons_n', { n: r.persons })
            + ' · ' + t(r.confirmed ? 'admin.calendar.tour_ok' : 'admin.calendar.tour_warn'),
    }));
}

export function rental_legend(t) {
    return ['info', 'ok', 'danger', 'muted'].map(tone => ({ tone, label: t('admin.calendar.rental_' + tone) }));
}
