<template>
    <!-- "My gear rentals" — the user's own rentals, read-only (GET get_gear_rental/my_rentals).
         Gear is taken and brought back at the shop; there is no booking here.
         docs/FUNCTIONS_DOCS/shop/gear_rental.md#my-gear-rentals -->
    <div class="row">
        <left-menu />
        <div class="col-sm-12">
            <breadcrumb />
            <h1 class="h3 mb-1">{{ $t('user.rentals.title') }}</h1>
            <p class="text-muted">{{ $t('user.rentals.intro') }}</p>

            <div v-if="loading" class="text-center py-4"><span class="spinner-border text-primary" aria-hidden="true"></span></div>
            <div v-else-if="!rentals.length" class="mr-empty">
                <i class="fa fa-suitcase" aria-hidden="true"></i>
                <p>{{ $t('user.rentals.empty') }}</p>
            </div>

            <div v-else class="mr-list">
                <article v-for="r in rentals" :key="r.id" class="mr-card" :class="'is-' + state(r)">
                    <header class="mr-card__head">
                        <strong>#{{ r.id }}</strong>
                        <span class="badge" :class="badge(r)">{{ $t('user.rentals.state_' + state(r)) }}</span>
                        <span v-if="r.status === 'active'" class="mr-card__due" :class="{ 'text-danger': r.is_overdue }">
                            <i class="fa fa-calendar-check-o" aria-hidden="true"></i>
                            {{ r.is_overdue ? $t('user.rentals.overdue_since', { date: date(r.due_at) }) : $t('user.rentals.due_back', { date: date(r.due_at) }) }}
                        </span>
                    </header>
                    <ul class="mr-card__items">
                        <li v-for="(i, k) in r.items" :key="k">
                            {{ i.quantity }} × {{ i.name }}
                            <small v-if="r.status === 'active' && i.out < i.quantity" class="text-muted">· {{ $t('user.rentals.out_n', { n: i.out }) }}</small>
                        </li>
                    </ul>
                    <dl class="mr-card__dl">
                        <dt>{{ $t('user.rentals.taken') }}</dt><dd>{{ date(r.start_at) }} · {{ $t('admin.gear_rental.days', { n: r.days }, r.days) }}</dd>
                        <template v-if="r.returned_at"><dt>{{ $t('user.rentals.returned') }}</dt><dd>{{ date(r.returned_at) }}</dd></template>
                        <template v-if="r.place"><dt>{{ $t('user.rentals.place') }}</dt><dd>{{ r.place }}</dd></template>
                        <dt>{{ $t('user.rentals.total') }}</dt>
                        <dd>
                            <strong>{{ money(r.grand_total) }}</strong>
                            <span v-if="r.late_fee || r.damage_charge" class="text-muted small"> ({{ $t('user.rentals.incl_extra') }})</span>
                            · <span :class="r.is_paid ? 'text-success' : 'text-warning'">{{ r.is_paid ? $t('user.rentals.paid') : $t('user.rentals.unpaid') }}</span>
                        </dd>
                        <template v-if="r.deposit"><dt>{{ $t('user.rentals.deposit') }}</dt><dd>{{ money(r.deposit) }} · {{ r.deposit_returned ? $t('user.rentals.deposit_back') : $t('user.rentals.deposit_held') }}</dd></template>
                    </dl>
                </article>
            </div>
        </div>
    </div>
</template>

<script>
import breadcrumb from '../../items/BreadcrumbComponent.vue'
import { rental_money } from '../gear_rental/rentalFormat.js'

export default {
    components: { breadcrumb },
    data() { return { loading: true, rentals: [] } },
    mounted() {
        axios.get('/get_gear_rental/my_rentals')
            .then(r => { this.rentals = (r.data && r.data.rentals) || [] })
            .catch(() => {})
            .finally(() => { this.loading = false })
    },
    methods: {
        money(v) { return rental_money(v) },
        state(r) { return r.status === 'active' ? (r.is_overdue ? 'overdue' : 'active') : r.status },
        badge(r) {
            return { active: 'text-bg-primary', overdue: 'text-bg-danger', returned: 'text-bg-success', cancelled: 'text-bg-secondary' }[this.state(r)]
        },
        date(v) {
            if (!v) return '—'
            const d = new Date(String(v).replace(' ', 'T'))
            return isNaN(d.getTime()) ? v : d.toLocaleString(this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })
        },
    },
}
</script>

<style scoped>
.mr-empty { padding: 2rem; text-align: center; color: var(--cg-stone); border: 1px dashed var(--cg-line); border-radius: var(--cg-r-lg); }
.mr-empty .fa { font-size: 2rem; color: var(--cg-muted); }
.mr-list { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); }
.mr-card { padding: 1rem 1.1rem; background: #fff; border: 1px solid var(--cg-line); border-left: 5px solid var(--cg-line); border-radius: var(--cg-r-lg); }
.mr-card.is-active { border-left-color: var(--cg-accent); }
.mr-card.is-overdue { border-left-color: #dc3545; background: #fdf2f3; }
.mr-card.is-returned { border-left-color: #2fa36b; }
.mr-card__head { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-bottom: .5rem; }
.mr-card__due { margin-left: auto; font-weight: 700; font-size: .9rem; }
.mr-card__items { margin: 0 0 .6rem; padding-left: 1.1rem; }
.mr-card__dl { display: grid; grid-template-columns: max-content 1fr; gap: .2rem .8rem; margin: 0; font-size: .92rem; }
.mr-card__dl dt { color: var(--cg-stone); font-weight: 600; }
.mr-card__dl dd { margin: 0; }
</style>
