// Printable rental receipt / agreement (rental details modal → Print). Opens a print
// window with the renter, period, gear, money, terms and two signature lines, in the
// rental's language (rentals.lang), like the receipt mail (RentalMailService).
// docs/FUNCTIONS_DOCS/shop/gear_rental.md#receipt

const L = {
    ka: {
        title: 'ქირაობის ხელშეკრულება / ქვითარი', renter: 'დამქირავებელი', phone: 'ტელეფონი', id_number: 'პირადი ნომერი',
        from: 'აღება', due: 'დაბრუნება', returned: 'დაბრუნდა', where: 'სად დავაბრუნო', gear: 'აღჭურვილობა', qty: 'რაოდ.',
        price: 'ფასი', total_line: 'ჯამი', subtotal: 'ქირა', discount: 'ფასდაკლება', total: 'სულ ქირა', late_fee: 'დაგვიანების საფასური',
        damage: 'დაზიანება / დაკარგვა', grand_total: 'სულ გადასახდელი', deposit: 'დეპოზიტი', deposit_kept: 'დეპოზიტიდან დაკავდა',
        paid: '✓ გადახდილია', unpaid: 'გადასახდელია დაბრუნებისას', back: 'დაბრუნდა', lost: 'დაკარგული', out: 'ჯერ არ დაბრუნებულა',
        terms: 'პირობები', sign_renter: 'დამქირავებლის ხელმოწერა', sign_staff: 'მაღაზია', days: 'დღე',
        rules: [
            'აღჭურვილობა დააბრუნე მაღაზიაში დაბრუნების დღემდე.',
            'ყოველი დაგვიანებული დღე ფასდება დღიური ფასით.',
            'დაზიანებული ან დაკარგული ნივთის ღირებულება დეპოზიტიდან იქვითება.',
            'აღჭურვილობას ვიღებ გამართულ მდგომარეობაში და ვიყენებ საკუთარი პასუხისმგებლობით.',
        ],
    },
    us: {
        title: 'Gear rental agreement / receipt', renter: 'Renter', phone: 'Phone', id_number: 'Personal no.',
        from: 'Taken', due: 'Due back', returned: 'Returned', where: 'Bring it back to', gear: 'Gear', qty: 'Qty',
        price: 'Price', total_line: 'Total', subtotal: 'Rental', discount: 'Discount', total: 'Rental total', late_fee: 'Late fee',
        damage: 'Damage / lost gear', grand_total: 'Total to pay', deposit: 'Deposit', deposit_kept: 'Kept from the deposit',
        paid: '✓ Paid', unpaid: 'To pay when the gear comes back', back: 'back', lost: 'lost', out: 'still out',
        terms: 'Terms', sign_renter: 'Renter signature', sign_staff: 'Shop', days: 'days',
        rules: [
            'Bring the gear back to the shop by the due date.',
            'Every late day is charged at the daily price.',
            'Damaged or lost gear is paid from the deposit.',
            'I take the gear in good condition and use it at my own risk.',
        ],
    },
}

const esc = v => String(v === null || v === undefined ? '' : v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))

function money(v) {
    const n = Number(v)
    if (isNaN(n)) return '—'
    return (Number.isInteger(n) ? String(n) : n.toFixed(2)) + ' ₾'
}

function when(v) {
    if (!v) return '—'
    const d = new Date(String(v).replace(' ', 'T'))
    if (isNaN(d.getTime())) return esc(v)
    const p = n => String(n).padStart(2, '0')
    return p(d.getDate()) + '.' + p(d.getMonth() + 1) + '.' + d.getFullYear() + ' ' + p(d.getHours()) + ':' + p(d.getMinutes())
}

export function receipt_html(r, shop = {}) {
    const l = L[r.lang === 'us' ? 'us' : 'ka']
    const rows = (r.items || []).map(i => {
        const notes = []
        if (i.returned_quantity && r.status === 'active') notes.push(i.returned_quantity + ' ' + l.back)
        if (i.lost_quantity) notes.push(i.lost_quantity + ' ' + l.lost)
        if (r.status === 'active' && i.outstanding && (i.returned_quantity || i.lost_quantity)) notes.push(i.outstanding + ' ' + l.out)
        return `<tr><td>${esc(i.gear_name)}${notes.length ? '<br><small>' + esc(notes.join(' · ')) + '</small>' : ''}${i.damage_note ? '<br><small>' + esc(i.damage_note) + '</small>' : ''}</td>`
            + `<td class="r">${i.quantity}</td><td class="r">${money(i.unit_price)}</td><td class="r">${money(i.line_total)}</td></tr>`
    }).join('')
    const line = (label, value, cls = '') => `<tr class="${cls}"><td colspan="3" class="r">${esc(label)}</td><td class="r">${value}</td></tr>`
    const extra = Number(r.late_fee) > 0 || Number(r.damage_charge) > 0

    return `<!DOCTYPE html><html lang="${r.lang === 'us' ? 'en' : 'ka'}"><head><meta charset="utf-8"><title>${esc(l.title)} #${r.id}</title>
<style>
body{font-family:system-ui,-apple-system,"Segoe UI",sans-serif;color:#15212b;margin:24px;font-size:13px}
h1{font-size:18px;margin:0 0 4px}.muted{color:#56646e}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:4px 24px;margin:14px 0}
.grid div span{display:block;font-size:11px;color:#56646e;text-transform:uppercase;letter-spacing:.04em}
table{width:100%;border-collapse:collapse;margin:12px 0}th,td{padding:6px 4px;border-bottom:1px solid #e3ded4;text-align:left;vertical-align:top}
th{font-size:11px;color:#56646e;text-transform:uppercase}.r{text-align:right;white-space:nowrap}.strong td{font-weight:700;font-size:14px}
ul{padding-left:18px;margin:6px 0}.sign{display:grid;grid-template-columns:1fr 1fr;gap:40px;margin-top:40px}
.sign div{border-top:1px solid #15212b;padding-top:4px;font-size:11px;color:#56646e}
.paid{font-weight:700;color:#1f7a4d}.unpaid{font-weight:700;color:#b26a00}
@media print{body{margin:10mm}}
</style></head><body>
<h1>${esc(l.title)} #${r.id}</h1>
<div class="muted">${esc(shop.name || 'climbing.ge')}${shop.address ? ' · ' + esc(shop.address) : ''}${shop.phone ? ' · ' + esc(shop.phone) : ''}</div>
<div class="grid">
<div><span>${esc(l.renter)}</span>${esc(r.renter || ((r.name || '') + ' ' + (r.surname || '')))}</div>
<div><span>${esc(l.phone)}</span>${esc(r.phone)}</div>
${r.id_number ? `<div><span>${esc(l.id_number)}</span>${esc(r.id_number)}</div>` : ''}
<div><span>${esc(l.where)}</span>${esc(r.warehouse_name || '')}</div>
<div><span>${esc(l.from)}</span>${when(r.start_at)} · ${r.days} ${esc(l.days)}</div>
<div><span>${esc(l.due)}</span>${when(r.due_at)}</div>
${r.returned_at ? `<div><span>${esc(l.returned)}</span>${when(r.returned_at)}</div>` : ''}
</div>
<table><thead><tr><th>${esc(l.gear)}</th><th class="r">${esc(l.qty)}</th><th class="r">${esc(l.price)}</th><th class="r">${esc(l.total_line)}</th></tr></thead>
<tbody>${rows}</tbody><tfoot>
${Number(r.discount) > 0 ? line(l.subtotal, money(r.subtotal)) + line(l.discount, '−' + money(r.discount)) : ''}
${line(l.total, money(r.total), extra ? '' : 'strong')}
${Number(r.late_fee) > 0 ? line(l.late_fee, money(r.late_fee)) : ''}
${Number(r.damage_charge) > 0 ? line(l.damage, money(r.damage_charge)) : ''}
${extra ? line(l.grand_total, money(r.grand_total), 'strong') : ''}
${Number(r.deposit) > 0 ? line(l.deposit, money(r.deposit)) : ''}
${Number(r.deposit_kept) > 0 ? line(l.deposit_kept, money(r.deposit_kept)) : ''}
</tfoot></table>
<p class="${r.is_paid ? 'paid' : 'unpaid'}">${esc(r.is_paid ? l.paid : l.unpaid)}</p>
<strong>${esc(l.terms)}</strong><ul>${l.rules.map(x => '<li>' + esc(x) + '</li>').join('')}</ul>
<div class="sign"><div>${esc(l.sign_renter)}</div><div>${esc(l.sign_staff)}</div></div>
<script>window.onload=function(){window.print()}<\/script>
</body></html>`
}

// open the print window (needs a click: popup blockers)
export function print_receipt(r, shop = {}) {
    const w = window.open('', '_blank', 'width=820,height=900')
    if (!w) return false
    w.document.open()
    w.document.write(receipt_html(r, shop))
    w.document.close()
    return true
}
