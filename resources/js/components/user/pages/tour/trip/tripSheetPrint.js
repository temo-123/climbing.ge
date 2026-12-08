// Printable trip sheet (Trip tools → Trip sheet → Print): per tour on the date, every group
// with phones, emergency contact, health notes, gear, transfer. Staff + guides.
// docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md#trip-sheet

const esc = v => String(v === null || v === undefined ? '' : v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))

export function trip_sheet_html(sheet, t) {
    const groups = (sheet.groups || []).map(g => {
        const rows = g.reservations.map(r => `<tr>
<td><strong>${esc(r.name)}</strong> #${r.id}${r.verified ? '' : ' <em>(' + esc(t('admin.tour_trip_tools.not_confirmed')) + ')</em>'}<br><small>${esc(r.phone)}</small></td>
<td class="c">${r.persons}</td>
<td>${esc(t('admin.tour_trip_tools.day_n', { n: r.day_n, of: r.days }))}<br><small>${esc(r.check_in)} → ${esc(r.end_date)}</small></td>
<td>${(r.trip || []).map(x => esc(x.label + ': ' + x.value)).join('<br>')}${r.gear_ready ? '<br>✓ ' + esc(t('admin.tour_trip.gear_prepared')) : ''}</td>
<td>${esc(r.emergency_name)}${r.emergency_phone ? '<br>' + esc(r.emergency_phone) : ''}</td>
<td>${esc(r.health_notes)}</td>
<td>${r.guide ? esc(r.guide.name) : ''}</td>
</tr>`).join('')
        const meet = g.meeting && g.meeting.point ? `<p>📍 ${esc(g.meeting.point)}${g.meeting.time ? ' · ' + esc(g.meeting.time) : ''}</p>` : ''
        return `<h2>${esc(g.tour)} — ${g.persons} 👤${g.transfer_seats ? ' · 🚐 ' + g.transfer_seats : ''}</h2>${meet}
<table><thead><tr><th>${esc(t('admin.tour_trip_tools.guest'))}</th><th>👤</th><th>${esc(t('admin.tour_trip_tools.day'))}</th><th>${esc(t('admin.tour_trip_tools.trip'))}</th><th>${esc(t('admin.tour_trip_tools.emergency'))}</th><th>${esc(t('admin.tour_trip_tools.health'))}</th><th>${esc(t('admin.tour_trip_tools.guide'))}</th></tr></thead><tbody>${rows}</tbody></table>`
    }).join('')

    return `<!DOCTYPE html><html><head><meta charset="utf-8"><title>${esc(t('admin.tour_trip_tools.sheet_title'))} ${esc(sheet.date)}</title>
<style>
body{font-family:system-ui,-apple-system,"Segoe UI",sans-serif;color:#15212b;margin:20px;font-size:12px}
h1{font-size:18px;margin:0 0 8px}h2{font-size:15px;margin:18px 0 4px}p{margin:2px 0 6px}
table{width:100%;border-collapse:collapse}th,td{border:1px solid #cfd6db;padding:5px;vertical-align:top;text-align:left}
th{background:#f1f3f4;font-size:11px}.c{text-align:center}small{color:#56646e}
@media print{body{margin:8mm}h2{page-break-after:avoid}tr{page-break-inside:avoid}}
</style></head><body>
<h1>${esc(t('admin.tour_trip_tools.sheet_title'))} — ${esc(sheet.date)} · ${sheet.persons} 👤</h1>
${groups || '<p>' + esc(t('admin.tour_trip_tools.no_trips')) + '</p>'}
<script>window.onload=function(){window.print()}<\/script></body></html>`
}

export function print_trip_sheet(sheet, t) {
    const w = window.open('', '_blank', 'width=1000,height=900')
    if (!w) return false
    w.document.open(); w.document.write(trip_sheet_html(sheet, t)); w.document.close()
    return true
}
